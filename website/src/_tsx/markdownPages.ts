// The pages of the website in Markdown, for AI agents that ask for it in the
// Accept header (infra/functions/phpstan-org-edge.js). They are made from the
// final HTML and not from our Markdown files, because many pages have parts
// that exist only in templates, and only Vite knows the addresses of images.

import type { Element, ElementContent, Nodes, Root } from 'hast';
import type { PhrasingContent, RootContent } from 'mdast';
import { defaultHandlers } from 'mdast-util-to-markdown';
import rehypeParse from 'rehype-parse';
import rehypeRemark, { type Options } from 'rehype-remark';
import remarkGfm from 'remark-gfm';
import remarkStringify, { type Options as StringifyOptions } from 'remark-stringify';
import { unified } from 'unified';
import type { Plugin } from 'vite';

const siteUrl = 'https://phpstan.org';

function find(node: Nodes, test: (element: Element) => boolean): Element | undefined {
	if (node.type === 'element' && test(node)) {
		return node;
	}
	for (const child of 'children' in node ? node.children : []) {
		const found = find(child, test);
		if (found !== undefined) {
			return found;
		}
	}
	return undefined;
}

function textOf(node: Nodes): string {
	if (node.type === 'text') {
		return node.value;
	}
	return 'children' in node ? node.children.map(textOf).join('') : '';
}

function hasClass(element: Element, name: string): boolean {
	return Array.isArray(element.properties.className) && element.properties.className.includes(name);
}

/** What is around the text or only for the eyes. Templates mark the rest with data-markdown="ignore". */
function isLeftOut(node: ElementContent): boolean {
	return node.type === 'element' && (
		['nav', 'aside', 'footer', 'button', 'input', 'script', 'style', 'svg'].includes(node.tagName)
		|| node.properties.ariaHidden === 'true'
		|| node.properties.dataMarkdown === 'ignore'
		|| (Array.isArray(node.properties.className) && node.properties.className.join(' ') === 'hidden') // what only the search reads
		|| hasClass(node, 'header-anchor')
		|| hasClass(node, 'footnote-backref')
		|| hasClass(node, 'footnotes-sep')
	);
}

function isTag(node: ElementContent | undefined, ...tagNames: string[]): boolean {
	return node?.type === 'element' && tagNames.includes(node.tagName);
}

/** Whether CSS sets two neighbors apart although there is no space between them. Images are on lines of their own. */
function areSetApart(a: ElementContent | undefined, b: ElementContent): boolean {
	const inline = ['a', 'span', 'time'];
	return a !== undefined && (isTag(a, 'img') || isTag(b, 'img') || (isTag(a, ...inline) && isTag(b, ...inline)));
}

/** The element without what is left out, and with a space where only CSS makes one. */
function readable(element: Element): Element {
	if (element.tagName === 'pre') {
		return element;
	}
	const children = element.children.filter((child) => !isLeftOut(child));
	return {
		...element,
		children: children.flatMap((child, i): ElementContent[] => [
			...areSetApart(children[i - 1], child) ? [{ type: 'text' as const, value: ' ' }] : [],
			child.type === 'element' ? readable(child) : child,
		]),
	};
}

/** The code of a block highlighted by markdown.ts. In a change to code, the + and - of its lines are classes. */
function codeOf(pre: Element): string {
	if (!hasClass(pre, 'has-diff')) {
		return textOf(pre);
	}
	const code = pre.children.find((child) => child.type === 'element')!;
	return code.children
		.filter((line) => line.type === 'element')
		.map((line) => `${hasClass(line, 'add') ? '+' : hasClass(line, 'remove') ? '-' : ' '}${textOf(line)}`)
		.join('\n');
}

const handlers: Options['handlers'] = {
	a(state, a: Element) {
		const url = state.resolve(String(a.properties.href));
		if (find(a, (element) => /^h\d$/.test(element.tagName)) !== undefined) {
			// a card: only its heading is the link, not each paragraph
			return state.toFlow(state.all(a)).map((block) => block.type === 'heading'
				? { ...block, children: [{ type: 'link', url, children: block.children as never }] }
				: block);
		}
		const children = state.all(a) as PhrasingContent[];
		if (children.every((child) => child.type === 'text' && child.value.trim() === '')) {
			return undefined;
		}
		const [first] = children;
		if (children.length === 1 && first!.type === 'text') {
			first.value = first.value.replace(/^\[(.+)\]$/, '$1');
		}
		return { type: 'link', url, children: children as never };
	},
	br(state, br: Element, parent) {
		return parent?.type === 'element' && /^h\d$/.test(parent.tagName) ? { type: 'text', value: ' ' } : { type: 'break' };
	},
	pre(state, pre: Element) {
		const language = pre.properties.dataLanguage;
		return {
			type: 'code',
			lang: typeof language === 'string' ? language.replace(/^diff-.*/, 'diff') : null,
			value: codeOf(pre).replace(/\n$/, ''),
		};
	},
	img(state, img: Element) {
		const { alt, src, dataMermaid } = img.properties;
		if (typeof dataMermaid === 'string') {
			return { type: 'code', lang: 'mermaid', value: dataMermaid.trim() };
		}
		// an image without a description says nothing to somebody who cannot see it
		return alt ? { type: 'image', url: state.resolve(String(src)), alt: String(alt) } : undefined;
	},
	video(state, video: Element) {
		const source = find(video, (element) => element.properties.src !== undefined);
		return source && { type: 'link', url: state.resolve(String(source.properties.src)), children: [{ type: 'text', value: 'Video' }] };
	},
	iframe(state, iframe: Element) {
		const url = state.resolve(String(iframe.properties.src));
		return { type: 'link', url, children: [{ type: 'text', value: String(iframe.properties.title ?? url) }] };
	},
	sup(state, sup: Element) {
		const label = /^\[(\d+)/.exec(textOf(sup))?.[1];
		return hasClass(sup, 'footnote-ref') && label !== undefined
			? { type: 'footnoteReference', identifier: label, label }
			: state.all(sup);
	},
	section(state, section: Element) {
		if (!hasClass(section, 'footnotes')) {
			return state.toFlow(state.all(section));
		}
		const items = section.children.flatMap((list) => list.type === 'element' ? list.children : []).filter((item) => item.type === 'element');
		return items.map((item, i) => ({
			type: 'footnoteDefinition',
			identifier: String(i + 1),
			label: String(i + 1),
			children: state.toFlow(state.all(item)),
		})) as RootContent[];
	},
	div(state, div: Element) {
		const children = state.toFlow(state.all(div));
		// the boxes with notes and warnings
		return hasClass(div, 'border-l-4') ? { type: 'blockquote', children } : children;
	},
};

/** Without the backslashes in addresses, which an agent would copy. Markdown does not need them there. */
const addressHandlers: StringifyOptions['handlers'] = {
	link: (...args) => defaultHandlers.link(...args).replace(/\\([&()])/g, '$1'),
	image: (...args) => defaultHandlers.image(...args).replace(/\\([&()])/g, '$1'),
};

const parser = unified().use(rehypeParse);
const converter = unified()
	.use(rehypeRemark, { handlers })
	.use(remarkGfm)
	.use(remarkStringify, { bullet: '-', rule: '-', handlers: addressHandlers });

interface MarkdownPage {
	title: string;
	url: string;
	description?: string;
	content: string;
}

/** The layout of every page in Markdown. */
function layout({ title, url, description, content }: MarkdownPage): string {
	return `---
title: ${JSON.stringify(title)}
url: ${url}
${description === undefined ? '' : `description: ${JSON.stringify(description)}\n`}---

${content.trim()}

---

List of the main pages: ${siteUrl}/llms.txt
`;
}

/** @param path of the page without .html, such as /user-guide/baseline */
export async function toMarkdown(html: string, path: string): Promise<string> {
	const document = parser.parse(html);
	const url = siteUrl + path;
	const main = find(document, (element) => element.tagName === 'main') ?? find(document, (element) => element.tagName === 'body')!;
	const title = textOf(find(document, (element) => element.tagName === 'title')!).replace(/ \| PHPStan$/, '');
	const description = find(document, (element) => element.tagName === 'meta' && element.properties.name === 'description');
	// <base> makes the converter write whole addresses
	const base: Element = { type: 'element', tagName: 'base', properties: { href: url }, children: [] };
	const content: Root = { type: 'root', children: [base, readable(main)] };
	const markdown = converter.stringify(await converter.run(content))
		.replaceAll('\u200b', ''); // lets long names wrap, and would break code copied from the page

	return layout({
		title,
		url,
		description: description && String(description.properties.content),
		content: find(main, (element) => element.tagName === 'h1') === undefined ? `# ${title}\n\n${markdown}` : markdown,
	});
}

/** Writes page.md next to each page.html. */
export function markdownPages(): Plugin {
	return {
		name: 'markdown-pages',
		apply: 'build',
		enforce: 'post', // after Vite puts the final addresses into the HTML
		async generateBundle(options, bundle) {
			for (const file of Object.values(bundle)) {
				if (file.type === 'asset' && file.fileName.endsWith('.html') && file.fileName !== '404.html') {
					const path = `/${file.fileName.slice(0, -'.html'.length)}`;
					this.emitFile({
						type: 'asset',
						fileName: `${path.slice(1)}.md`,
						source: await toMarkdown(String(file.source), path === '/index' ? '/' : path),
					});
				}
			}
		},
	};
}

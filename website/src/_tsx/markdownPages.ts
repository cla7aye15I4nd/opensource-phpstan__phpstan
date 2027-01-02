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
import remarkParse from 'remark-parse';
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
	return node.type === 'comment' || node.type === 'element' && (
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

/**
 * The items of a list marked with data-markdown="join": a name and links in each. Many rules report
 * an error in one shared place, so the names with the same links are joined into one item.
 */
function joinedItems(list: Element): Element[] {
	const groups = new Map<string, { names: string[]; rest: ElementContent[] }>();
	for (const item of list.children) {
		if (item.type === 'element') {
			const [name, ...rest] = item.children;
			const links = rest.map((child) => child.type === 'element' ? `${String(child.properties.href)} ${textOf(child)}` : '').join(' ');
			const group = groups.get(links) ?? { names: [], rest };
			group.names.push(textOf(name!).trim());
			groups.set(links, group);
		}
	}
	return [...groups.values()].map(({ names, rest }) => ({
		type: 'element',
		tagName: 'li',
		properties: {},
		children: [{ type: 'text', value: `${names.join(', ')} ` }, ...rest],
	}));
}

/** The element without what is left out, and with a space where only CSS makes one. */
function readable(element: Element): Element {
	if (element.tagName === 'pre') {
		return element;
	}
	const children = (element.properties.dataMarkdown === 'join' ? joinedItems(element) : element.children).filter((child) => !isLeftOut(child));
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
	a(state, a: Element, parent) {
		const url = state.resolve(String(a.properties.href)).replace(/\?ref_src=.*$/, ''); // in embedded tweets
		if (find(a, (element) => /^h\d$/.test(element.tagName)) !== undefined) {
			// a card: only its heading is the link, not each paragraph
			return state.toFlow(state.all(a)).map((block) => block.type === 'heading'
				? {
					...parent?.type === 'element' && parent.tagName === 'li' ? { type: 'paragraph' } : block,
					children: [{ type: 'link', url, children: block.children as never }],
				}
				: block);
		}
		// of a logo, the name is enough
		const children = (state.all(a) as PhrasingContent[])
			.map((child) => child.type === 'image' ? { type: 'text' as const, value: child.alt ?? '' } : child);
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
		const src = String(iframe.properties.src);
		const youTubeId = /youtube\.com\/embed\/([\w-]+)/.exec(decodeURIComponent(src))?.[1];
		const url = youTubeId === undefined ? state.resolve(src) : `https://www.youtube.com/watch?v=${youTubeId}`;
		return { type: 'link', url, children: [{ type: 'text', value: String(iframe.properties.title ?? 'Video') }] };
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

const markdownParser = unified().use(remarkParse).use(remarkGfm);

/** What the Markdown means, without where it is written. */
function meaningOf(markdown: string): string {
	return JSON.stringify(markdownParser.parse(markdown), (key, value: unknown) => key === 'position' ? undefined : value);
}

/** Without the backslashes that change nothing, such as in argument.\*, because an agent would copy them. */
function withoutNeedlessEscapes(markdown: string): string {
	// both of a pair, such as the parentheses in an address
	const withoutAll = markdown.replace(/\\([^a-z\d\s])/gi, '$1');
	if (withoutAll === markdown || meaningOf(withoutAll) === meaningOf(markdown)) {
		return withoutAll;
	}
	let result = markdown;
	for (let i = result.lastIndexOf('\\'); i !== -1; i = i === 0 ? -1 : result.lastIndexOf('\\', i - 1)) {
		const shorter = result.slice(0, i) + result.slice(i + 1);
		if (/^[^a-z\d\s]/i.test(result.slice(i + 1)) && meaningOf(shorter) === meaningOf(result)) {
			result = shorter;
		}
	}
	return result;
}

const blockHandlers: StringifyOptions['handlers'] = {
	heading: (...args) => withoutNeedlessEscapes(defaultHandlers.heading(...args)),
	paragraph: (...args) => withoutNeedlessEscapes(defaultHandlers.paragraph(...args)),
};

const parser = unified().use(rehypeParse);
const converter = unified()
	.use(rehypeRemark, { handlers })
	.use(remarkGfm, { tablePipeAlign: false })
	.use(remarkStringify, { bullet: '-', rule: '-', handlers: blockHandlers });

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
		.replaceAll('\u200b', '') // lets long names wrap, and would break code copied from the page
		.replaceAll('\u00a0', ' ');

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

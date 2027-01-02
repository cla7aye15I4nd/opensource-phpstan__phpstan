import ko from '@tko/build.reference';
import type {Analytics} from './Analytics.ts';
import type {Audience, VisitResponse, VisitsResponse} from './apiTypes.ts';
import {audienceTexts} from './audiences.ts';
import {formatCountry, formatDuration, formatNumber, formatShare, formatTime} from './format.ts';
import {Toolbar} from './Toolbar.tsx';

/** People are left out on purpose, the API does not return them. */
const audiences: readonly Audience[] = ['ai_agents', 'ai_search', 'ai_training', 'other_bots', 'scripts'];

/** What each bot and script did when it came, so that we can tell what kind of a client it was. */
export function VisitsPage(analytics: Analytics): JSX.Element {
	return (
		<div>
			{Toolbar(analytics, ['audience', 'bot'], false)}
			<section class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs sm:p-5">
				<div class="mb-4 flex flex-wrap gap-1 text-sm">
					{audiences.map((audience) => AudienceLink(analytics, audience))}
				</div>
				{ko.pureComputed(() => {
					const visits = analytics.visits();

					return visits === null ? null : <div>{Visits(analytics, visits)}</div>;
				})}
				<p class="mt-4 text-xs text-gray-500">
					A visit is made of requests from one IP address with one User-Agent, until it is silent for 30 minutes or the day ends.
					People are not here, and neither is ChatGPT-User, which changes its IP address with each request.
				</p>
			</section>
		</div>
	);
}

function AudienceLink(analytics: Analytics, audience: Audience): JSX.Element {
	const isSelected = ko.pureComputed(() => analytics.router.currentRoute().query.audience === audience);

	return (
		<a
			class={ko.pureComputed(() => `flex items-center gap-1.5 rounded-md px-2.5 py-1 ${isSelected() ? 'bg-gray-200 text-gray-900' : 'text-gray-600 hover:bg-gray-100'}`)}
			aria-current={ko.pureComputed(() => isSelected() ? 'true' : undefined)}
			{...analytics.router.link(() => analytics.change({audience: isSelected() ? undefined : audience, bot: undefined}))}
		>
			<span class={`size-2.5 rounded-xs ${audienceTexts[audience].background}`} />
			{audienceTexts[audience].label}
		</a>
	);
}

function Visits(analytics: Analytics, {total, visits}: VisitsResponse): JSX.Element[] {
	if (visits.length === 0) {
		return [<p class="py-8 text-center text-sm text-gray-500">Nobody came in this period.</p>];
	}

	return [
		<p class="mb-3 text-sm text-gray-600">
			<strong class="font-semibold text-gray-900">{formatNumber(total)}</strong>
			{total === 1 ? ' visit' : ' visits'}
			{total > visits.length ? `. These ${visits.length} have the most requests.` : null}
		</p>,
		<div class="divide-y divide-gray-200 border-y border-gray-200">{visits.map((visit) => Visit(analytics, visit))}</div>,
	];
}

function Visit(analytics: Analytics, visit: VisitResponse): JSX.Element {
	const {started, seconds, audience, bot, label, userAgent, network, country, requests, pages, notFound, visited} = visit;
	const shown = visited.slice(0, 15);

	return (
		<details class="group text-sm">
			<summary class="grid cursor-pointer list-none grid-cols-[1fr_auto] items-center gap-x-4 gap-y-0.5 rounded px-1 py-2 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-indigo-500 sm:grid-cols-[1fr_6rem_5rem_6rem]">
				<span class="flex min-w-0 items-center gap-2">
					<span class={`size-2.5 shrink-0 rounded-xs ${audienceTexts[audience].background}`} title={audienceTexts[audience].label} />
					<span class="truncate text-gray-800" title={userAgent}>{userAgent === '-' ? 'Without a User-Agent' : userAgent}</span>
				</span>
				<span class="text-right font-medium tabular-nums">{formatNumber(pages)} {pages === 1 ? 'page' : 'pages'}</span>
				<span class="col-start-1 pl-4.5 text-xs text-gray-500 tabular-nums sm:col-start-auto sm:pl-0 sm:text-right">{formatDuration(seconds)}</span>
				<span class="text-right text-xs text-gray-500 tabular-nums">{formatTime(started)}</span>
			</summary>
			<div class="grid gap-3 px-1 pb-4 pt-1 sm:pl-5.5 md:grid-cols-2">
				<div class="space-y-1 text-gray-600">
					<p class="break-words text-gray-800">{userAgent}</p>
					<p>
						<a class="text-indigo-600 hover:underline" {...analytics.router.link(() => analytics.go('bot', {bot}))}>{label}</a>
						{` · AS${network}${country === '' ? '' : ` · ${formatCountry(country)}`}`}
					</p>
					<p>{`${formatNumber(requests)} ${requests === 1 ? 'request' : 'requests'} for pages${notFound === 0 ? '' : `, ${formatShare(notFound, requests)} not found`}`}</p>
					{Signs(visit).map((sign) => <p>{sign}</p>)}
				</div>
				<div class="min-w-0">
					<ol class="space-y-0.5 text-gray-700">{shown.map((page) => <li class="truncate" title={page}>{page}</li>)}</ol>
					{pages > shown.length ? <p class="mt-1 text-gray-500">{`and ${formatNumber(pages - shown.length)} more`}</p> : null}
				</div>
			</div>
		</details>
	);
}

/** What else tells clients apart. */
function Signs({signatureAgent, markdown, assets, readRobotsTxt, readSitemap}: VisitResponse): string[] {
	return [
		...readRobotsTxt ? ['Read robots.txt'] : [],
		...readSitemap ? ['Read the sitemap'] : [],
		...markdown > 0 ? ['Asked for Markdown'] : [],
		...assets > 0 ? [`Loaded ${formatNumber(assets)} images, styles and scripts`] : [],
		...signatureAgent === '' ? [] : [`Says it is ${signatureAgent} in an unverified signature`],
	];
}

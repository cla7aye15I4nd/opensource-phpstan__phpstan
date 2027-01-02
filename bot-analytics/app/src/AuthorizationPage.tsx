import ko from '@tko/build.reference';
import {buttonClass, ErrorMessage} from './AccessPage.tsx';
import type {Authorization} from './Authorization.ts';

/** Asks the owner whether claude.ai may use the MCP server. */
export function AuthorizationPage(authorization: Authorization): JSX.Element {
	return (
		<div class="flex min-h-dvh items-center justify-center px-4 py-10">
			<main class="w-full max-w-sm">
				{ko.pureComputed(() => {
					const deniedUrl = authorization.deniedUrl();

					return deniedUrl === null ? null : Question(authorization, deniedUrl);
				})}
				{ErrorMessage(authorization.error)}
			</main>
		</div>
	);
}

function Question(authorization: Authorization, deniedUrl: string): JSX.Element {
	return (
		<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-xs">
			<h1 class="text-xl font-semibold tracking-tight">Connect Claude to phpstan.org traffic?</h1>
			<p class="mt-2 text-sm text-gray-600">For 30 days, or until you connect it again, <strong class="font-semibold text-gray-900">claude.ai</strong> will be able to:</p>
			<ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-600">
				<li>read the reports of the dashboard</li>
				<li>run any read-only SQL query over the counts and the access logs, with IP addresses replaced in the results</li>
			</ul>
			<p class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">Continue only if you have just started this in your own Claude account. If a link from somebody else brought you here, close the page.</p>
			<button type="button" class={buttonClass} ko-disable={authorization.isBusy} ko-click={() => void authorization.allow()}>Allow with passkey</button>
			<a class="mt-2 block rounded-lg px-4 py-2 text-center text-sm font-semibold text-gray-600 hover:bg-gray-100 hover:text-gray-900" href={deniedUrl}>Cancel</a>
		</div>
	);
}

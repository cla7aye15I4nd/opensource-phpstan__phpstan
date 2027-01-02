import ko from '@tko/build.reference';
import {messageOf} from './Access.ts';
import {ApiError, callApi} from './api.ts';
import {usePasskey} from './passkeys.ts';

/** claude.ai sends the owner to this address. The API gives it in the metadata of the OAuth server. */
export const authorizationPath = '/oauth/authorize';

/** Lets claude.ai use the MCP server. The API checks the query that claude.ai sent, here it is only passed on. */
export class Authorization {
	/** Null until the API says that the request is valid. */
	readonly deniedUrl = ko.observable<string | null>(null);
	readonly isBusy = ko.observable(false);
	readonly error = ko.observable<string | null>(null);

	private readonly query = window.location.search;

	constructor() {
		void this.run(async () => {
			this.deniedUrl((await callApi('POST /api/oauth/authorization/challenge', {query: this.query})).deniedUrl);
			this.isBusy(false);
		});
	}

	async allow(): Promise<void> {
		await this.run(async () => {
			// a new one each time, because it expires and works only once
			const challenge = await callApi('POST /api/oauth/authorization/challenge', {query: this.query});
			const credential = await usePasskey(challenge);
			const {redirectUrl} = await callApi('POST /api/oauth/authorization', {query: this.query, body: {challenge: challenge.challenge, credential}});
			// stays busy, because a second approval would end the first one
			window.location.assign(redirectUrl);
		});
	}

	private async run(action: () => Promise<void>): Promise<void> {
		this.isBusy(true);
		this.error(null);
		try {
			await action();
		} catch (e) {
			this.error(e instanceof ApiError && e.status === 400
				? 'This is not a valid request from claude.ai. Start connecting again in Claude.'
				: messageOf(e, 'This passkey does not open the dashboard.'));
			this.isBusy(false);
		}
	}
}

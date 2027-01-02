import tailwindcss from '@tailwindcss/vite';
import {defineConfig} from 'vite';

const api = process.env.API_URL ?? 'http://127.0.0.1:8000';
// the same paths as in infra/lib/analytics-stack.ts
const proxy = {'/api': api, '/.well-known/oauth-': api};

export default defineConfig({
	plugins: [tailwindcss()],
	// The same JSX settings as in tsconfig.json
	oxc: {
		jsx: {
			runtime: 'classic',
			pragma: 'ko.jsx.createElement',
			pragmaFrag: 'ko.jsx.Fragment',
		},
	},
	// website/src/js/tsx.ts would otherwise bring its own copy
	resolve: {dedupe: ['@tko/build.reference']},
	server: {proxy},
	preview: {proxy},
});

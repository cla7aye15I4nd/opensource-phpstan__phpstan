# Bot Analytics

<https://botanalytics.phpstan.org> shows who reads phpstan.org, including AI agents and other bots, which Fathom Analytics cannot see. Only the owner of its passkey can open it.

| Directory | Holds |
| --- | --- |
| `api/` | Headless Symfony API on PHP 8.5, which is the newest version that Bref 3 supports |
| `app/` | Single page application in TKO with TSX templates |
| `infra/` | CDK stack `PhpstanOrgBotAnalytics` in `us-east-1` |

The data come from `website/infra`: it logs the requests and every hour adds them up in the Athena table `phpstan_org.page_requests`, which has no IP addresses and is kept after the logs are deleted. The reports come only from that table, so the last hour appears after its 20th minute, or later when CloudFront delivers the logs late. Visits come from the view `phpstan_org.visits`, which counts them from the logs each time, so they go back only 90 days.

## API

- Organized by domain: `src/Traffic` says what is counted and for which period, `src/Report` turns that into what the dashboard shows, `src/Visits` lists single visits of bots and scripts, `src/Access` decides who may see it, `src/Mcp` answers agents, `src/OAuth` lets claude.ai in.
- **Business logic is pure.** It gets DTOs and returns DTOs, without the clock, the container or any reading of data: `Period`, `TrafficQuery`, `TrafficCounter`, `ReportBuilder`, `PasskeyVerifier`. Controllers put these together.
- Business logic has unit tests with 100 % coverage and 100 MSI in Infection, where PHPStan kills mutants as well. Controllers, MCP tools, storages, repositories, DTOs and the sample data are left out by the ends of their names in `phpunit.xml` and `infection.json5`. Integration tests cover them with made-up answers of Athena (`tests/FakeHttpClient.php`), because it does not run locally. `AthenaTrafficRepository` has none.
- Athena understands some SQL differently from Trino, so a query that works in a local Trino may still fail. After changing `TrafficQuery` or `VisitsSql`, run its SQL in the workgroup `phpstan-org-access-logs`.
- `TrafficRepository` and `VisitsRepository` read from Athena in `prod`. In `dev` and `test`, they make the data up (`src/Sample`).
- A report ends with the last hour that is over, and is compared with a period of the same length. Days are in UTC, as in the logs.
- Classes that end with `Response` are what the API returns. Classes that end with `Payload` are what it accepts. After changing them, `ReportQuery` or `VisitsQuery`, run `bin/generate-api-types`, which writes `app/src/apiTypes.ts`.
- Our own traffic (`Audience::Own`) is only at the end of the list of bots, in gray. No total, chart or other list has it, which `TrafficQuery` and `ReportBuilder` take care of.
- `/api/visits` returns at most 200 visits with the most requests, from at most 31 days, because it reads the raw logs. What a visit is and who is left out is decided by the view in `website/infra`, never here. Deploy a change of the view first.
- `Bot` has the same names as the list in `website/infra/lib/access-logs-queries.ts`. Change both.

### Access

- There is one passkey. The first visit creates it, which needs the setup code from AWS Secrets Manager (`phpstan-org-bot-analytics-setup-code`), otherwise whoever came first would own the dashboard. Later the API refuses to create another one.
- A browser stays signed in for 28 days from the sign-in. Its cookie holds a random token, of which the API keeps only the hash.
- One DynamoDB table holds the passkey (`passkey`), sessions (`session#…`), challenges, the connection of claude.ai (`claude`) and its access tokens. DynamoDB deletes the expired ones later, so the code checks `expiresAt` as well.
- **To replace a lost passkey, delete all items of the table `phpstan-org-bot-analytics`.** It also signs out every browser and disconnects claude.ai. The setup code then works again.
- The passkey belongs to the domain in `ORIGIN`. After a change of the domain, it has to be created again.
- Everything except `/api/session`, `/api/passkey`, the MCP server and the OAuth endpoints needs a session (`config/packages/security.yaml`).

### MCP server

`/api/mcp` lets agents in Amp, and `/api/mcp/claude` lets claude.ai, ask about the production data: `report` returns what the dashboard shows, `query` runs any SQL over the counts and the raw access logs, `query_result` returns the rows of a slow one, and `saved_queries` has those from `website/infra/lib/access-logs-queries.ts`.

- Amp signs a token for each call ([Workload Identity](https://ampcode.com/docs/customize/mcp#amp-workload-identity)), so there is no key to store. Symfony checks the signature, the issuer, the audience (`ORIGIN`) and the expiry. `AmpUserProvider` then allows only private threads of one user in one project, both set in `infra/bin/infra.ts`.
- It is added to the project in Amp with the authentication `workload-identity`. A token from `amp orb id-token` is refused, because any program in an orb can get one.
- **To connect claude.ai, add a custom connector with the URL `https://botanalytics.phpstan.org/api/mcp/claude` and keep the offered OAuth settings.** It opens `/oauth/authorize`, where the owner allows it with the passkey. Being signed in is not enough.
- The API is the OAuth server (`src/OAuth`). It accepts only claude.ai and its callback, and nobody can register another client. The tokens open nothing but `/api/mcp/claude`.
- An access token lasts an hour. The connection ends after 30 days, with the next approval, or when a code or a refresh token is used for the second time. To end it at once, delete the item `claude` of the table `phpstan-org-bot-analytics`.
- API Gateway gets its own host instead of ours, so addresses in the answers for claude.ai come from `ORIGIN` and never from the request.
- **The IAM role is what makes SQL read-only.** Never let the function write to Glue or to the buckets of the tables.
- IP addresses in results are replaced (`QueryResult`). This prevents accidents, not a query that hides them on purpose.
- It has no sessions, because each request may reach another instance of the function.
- The skill `classify-bot-visits` in `.claude/skills` sorts visits by what they did. Its rules are only there, not in the dashboard.
- Agents read the PHPDoc of `TrafficTools`. Update the columns in `query` when the tables change.

Tests and development need DynamoDB Local on port 8001.

```sh
docker run -p 8001:8000 amazon/dynamodb-local

cd bot-analytics/api
composer install
export APP_ENV=test
bin/console cache:warmup
vendor/bin/phpunit
vendor/bin/phpstan
vendor/bin/infection --threads=max
vendor/bin/phpcs
vendor/bin/composer-dependency-analyser
bin/generate-api-types
```

## App

- `Router.ts` works like Vue Router: `currentRoute` is an observable, `push()` adds an entry to the history and `link()` gives the attributes of an `<a>`. `routes.ts` is its part without a browser, which has tests.
- The period, the comparison and the filters are in the address, so that they can be linked to and the back button undoes them. `Analytics` loads the report whenever the address changes. `load()` must read the route itself and not a computed made from it, which may still have its old value.
- Templates are functions called as `{View(analytics)}`. What has its own state is a `ko.Component`, rendered with `{...component(Box, params)}`.
- `Access` says what the visitor can do. `Analytics` starts only after signing in, and a 401 reloads the page, which forgets the loaded reports.
- Passkeys go through `@simplewebauthn/browser`, as in Chapterize. It does not rely on `toJSON()` of the credential.
- The typings of TKO and JSX, `mount()`, `when()`, the colors and the ESLint rule for bindings come from `website/`.

```sh
cd bot-analytics/app
npm ci
npm run check      # tsc and ESLint
npm test
npm run dev        # expects the API on port 8000, or set API_URL

# in bot-analytics/api, with the setup code "local"
export AWS_ENDPOINT_URL=http://127.0.0.1:8001 AWS_REGION=us-east-1 AWS_ACCESS_KEY_ID=x AWS_SECRET_ACCESS_KEY=x
export APP_ENV=dev ACCESS_TABLE=analytics ORIGIN=http://localhost:5173 SETUP_CODE=local
bin/create-local-table
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8000 -t public public/index.php
```

## Deployment

`.github/workflows/bot-analytics.yml` runs all checks and deploys every push to `2.4.x` that changes `bot-analytics/`. CloudFront serves the app from S3 and passes `/api/*` to API Gateway and the Lambda function, so both are on one domain.

```sh
cd bot-analytics/infra
npm ci
npm run check
npm test
mkdir -p ../app/dist && npx cdk synth --quiet
```

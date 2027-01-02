WITH kinds AS (
	SELECT *, CASE
		-- looks for holes: known scanners, mostly missing pages, or files that only an attacker wants
		WHEN regexp_like(user_agent, '(?i)paloaltonetworks|censys|zgrab|nuclei|masscan')
			OR not_found * 2 >= requests AND (
				requests >= 5 AND audience <> 'ai_agents'
				OR any_match(visited, page -> regexp_like(page, '(?i)\.(php|sql|zip|bak|aspx?|jsp)$|/wp-|/\.(env|git|svn|hg|aws|ds_store)'))
			) THEN 'scanner'
		-- checks that a page is there, or makes its preview
		WHEN regexp_like(user_agent, '(?i)lychee|check|verification|ohdear|uptime|monitor|externalhit|favicon|\brss\b|thunderbird|prefetch proxy')
			OR audience <> 'ai_agents' AND pages <= 3 AND requests >= 5 AND requests >= pages * 3 THEN 'checker'
		-- reads for somebody who has just asked; markdown-browser is anybody who wants Markdown, so a crawler may hide there
		WHEN audience = 'ai_agents' AND bot <> 'markdown-browser'
			OR regexp_like(user_agent, '(?i)opencode|copilot|coding-agent')
			OR audience = 'ai_agents' AND pages < 20 AND NOT regexp_like(user_agent, '(?i)bot|crawl|spider') THEN 'agent'
		-- collects pages for later: says so, or reads too many of them
		WHEN audience <> 'scripts' OR pages >= 20 OR read_robots_txt OR read_sitemap
			OR regexp_like(user_agent, '(?i)compatible;|https?://') THEN 'crawler'
		-- has the User-Agent of a browser, but not the headers that browsers send
		WHEN user_agent LIKE 'Mozilla/%' THEN 'disguised'
		-- curl, libraries and clients without a name
		ELSE 'script'
	END AS kind
	FROM phpstan_org.visits
	WHERE day BETWEEN '2027/01/01' AND '2027/01/07'
)
SELECT
	kind,
	count(*) AS visits,
	sum(requests) AS requests,
	count_if(pages = 1) AS one_page_visits,
	approx_percentile(pages, 0.5) AS median_pages,
	max(pages) AS most_pages,
	count(DISTINCT user_agent) AS user_agents
FROM kinds
GROUP BY kind
ORDER BY visits DESC

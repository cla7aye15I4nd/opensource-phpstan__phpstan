---
name: analyse-with-phpstan
description: Analyse PHP code with PHPStan via the playground API. Tests across all PHP versions (7.2–8.6) and reports errors grouped by version. Supports configuring level, strict rules, and bleeding edge.
argument-hint: <php-code-or-file>
disable-model-invocation: false
---

# Analyse PHP code with PHPStan

Analyse PHP code using the PHPStan playground API at `https://api.phpstan.org/analyse`. This runs PHPStan across PHP versions 7.2–8.6 and returns errors for each version.

The code to analyse: `$ARGUMENTS`

## Step 1: Prepare the code

Get the PHP code to analyse. If `$ARGUMENTS` is a file path, read the file contents. The code must start with `<?php`.

## Step 2: Determine settings

Unless the user specified otherwise, use these defaults:
- **level**: `"10"` (strictest)
- **strictRules**: `false`
- **bleedingEdge**: `false`
- **treatPhpDocTypesAsCertain**: `true`

If the user asked for strict rules or bleeding edge, set those to `true`.

## Step 3: Call the playground API

Submit the code via POST. This saves the result and prints its ID:

```bash
curl -fsS -X POST 'https://api.phpstan.org/analyse' \
  -H 'Content-Type: application/json' \
  -d '{
    "code": "<PHP code, JSON-escaped>",
    "level": "<level>",
    "strictRules": <true|false>,
    "bleedingEdge": <true|false>,
    "treatPhpDocTypesAsCertain": <true|false>,
    "saveResult": true
  }' | jq -r .id
```

The code value must be properly JSON-escaped (escape quotes, backslashes, newlines).

## Step 4: Read the result

```bash
curl -fsS 'https://phpstan.org/r/<id>.md'
```

The Markdown contains the settings, the code, and a `## PHP …` section for each group of PHP versions with the same errors. Each error has its line, message, identifier in square brackets, and an optional tip.

## Step 5: Present the results

Output:

1. The playground link: `https://phpstan.org/r/<id>`
2. The level, and whether strict rules and bleeding edge were on
3. The `## PHP …` sections as they are, or **No errors found on any PHP version.** if none of them has errors

#!/usr/bin/env bash
# Opens a GitHub issue when a scheduled workflow run fails, or comments on the issue
# already open for that workflow, so a weekly failure is not missed.
#
# Usage: report-scheduled-failure.sh "<issue title>" [details-file]
# Needs GH_TOKEN (issues: write), GITHUB_REPOSITORY and RUN_URL in the environment.
set -euo pipefail

title=$1
details=${2:-}
body=$(mktemp)

{
	echo "The scheduled run failed: $RUN_URL"
	if [ -n "$details" ] && [ -s "$details" ]; then
		echo
		echo '```'
		head -c 60000 "$details"
		echo '```'
	fi
} > "$body"

number=$(TITLE="$title" gh issue list --repo "$GITHUB_REPOSITORY" --state open --search "in:title $title" \
	--json number,title --jq '.[] | select(.title == env.TITLE) | .number' | head -1)

if [ -n "$number" ]; then
	gh issue comment "$number" --repo "$GITHUB_REPOSITORY" --body-file "$body"
else
	gh issue create --repo "$GITHUB_REPOSITORY" --title "$title" --body-file "$body"
fi

#!/usr/bin/env bash
# Fail when the built roadmap app and its stylesheets come from different builds: a component's
# style code (data-v-...) changes with the component, and its design is lost when only one side has it.
set -euo pipefail
cd "$(dirname "$0")/.."

codes() { grep -o 'data-v-[0-9a-f]\{8\}' "$1" | sort -u; }
for css in assets/css/roadmap-app.css assets/css/roadmap-app-rtl.css; do
	if ! diff <(codes assets/js/roadmap-app.js) <(codes "$css"); then
		echo "FAIL: $css and assets/js/roadmap-app.js are from different builds. Copy both from one 'npm run build' in vue-app."
		exit 1
	fi
done
echo "roadmap app and its styles match"

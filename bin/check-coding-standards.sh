#!/usr/bin/env bash
# Fail on a WordPress coding standards error in a PHP line changed since the base branch.
#
# Older code is not reformatted, so only changed lines count, and layout and word order (spaces, brackets,
# array style, short ternaries, Yoda) do not: half the files are laid out the other way. bin/ is not shipped.
#
# Usage: bin/check-coding-standards.sh [base]   (default origin/main; PHPCS=<path> picks the phpcs)
set -euo pipefail
cd "$(dirname "$0")/.."

base="$(git merge-base "${1:-origin/main}" HEAD)"
phpcs="${PHPCS:-phpcs}"
layout='WhiteSpace|FunctionCallSignature|ArrayDeclarationSpacing|ArrayBraceSpacing|ArgumentSpacing|ControlSignature|EmbeddedPhp|DisallowShortArraySyntax|DisallowShortTernary|YodaConditions'

files=()
while IFS= read -r file; do files+=("$file"); done < <(git diff --name-only --diff-filter=d "$base" -- '*.php' ':!bin')
[ "${#files[@]}" -gt 0 ] || { echo "OK: no PHP changes."; exit 0; }

# file:line of every changed line.
changed=$(git diff -U0 --diff-filter=d "$base" -- '*.php' ':!bin' | awk '
	/^\+\+\+ b\// { file = substr($0, 7) }
	/^@@/ { split(substr($3, 2), at, ","); n = (at[2] == "" ? 1 : at[2]); for (i = 0; i < n; i++) print file ":" at[1] + i }')

# phpcs exits 1 or 2 when it finds something, and 3 or more when it could not run.
code=0
report=$($phpcs --standard=WordPress-Extra --report=emacs --basepath=. -s -q -n "${files[@]}") || code=$?
[ "$code" -lt 3 ] || { echo "$report"; echo "phpcs could not run (exit $code)."; exit 2; }

hits=$(awk -F: 'NR == FNR { seen[$0]; next } ($1 ":" $2) in seen' <(echo "$changed") <(echo "$report" | grep -vE "\(.*($layout).*\)$" || true))
if [ -n "$hits" ]; then
	echo "$hits"
	echo "Coding standards errors in changed lines."
	exit 1
fi
echo "OK: no coding standards errors in the changed lines of ${#files[@]} PHP files."

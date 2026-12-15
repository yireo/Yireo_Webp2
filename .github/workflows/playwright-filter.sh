#!/usr/bin/env bash
# From the module root, print a Playwright file filter, or nothing to skip this run.
set -eu
theme=$1
[[ -d Test/Playwright ]] || exit 0
module=$(jq -er '.module_name' MODULE.json)
requires_hyva=$(jq -r 'any((.require // {}) | keys[]; startswith("hyva-themes/") or . == "loki-checkout/magento2-hyva")' composer.json)
if [[ ${module,,} == *hyva* || $requires_hyva == true ]]; then
  # Even unqualified specs for this module need a Hyva installation.
  [[ $theme == hyva ]] || exit 0
  filter='/Test/Playwright/'
  path_match=()
elif grep -rqs --include='*.ts' --exclude-dir=node_modules 'Hyva/' Test/Playwright; then
  # Specs that switch themes themselves (like a list with Magento/luma and Hyva/default-csp) need a Hyva installation,
  # so the Hyva run covers all themes.
  [[ $theme == hyva ]] || exit 0
  filter='/Test/Playwright/'
  path_match=()
elif [[ $theme == hyva ]]; then
  filter='/Test/Playwright/.*hyva'
  path_match=(-ipath '*hyva*')
else
  filter='/Test/Playwright/(?!.*hyva)'
  path_match=('!' -ipath '*hyva*')
fi

spec=$(find Test/Playwright -name node_modules -prune -o -type f -name '*.spec.ts' "${path_match[@]}" -print -quit)
if [[ -n $spec ]]; then
  echo "$filter"
fi

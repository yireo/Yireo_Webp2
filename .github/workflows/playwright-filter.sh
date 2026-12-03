#!/usr/bin/env bash
# From the module root, print a Playwright file filter, or nothing to skip this run.
set -eu
theme=$1
module=$(jq -er '.module_name' MODULE.json)
requires_hyva=$(jq -r 'any((.require // {}) | keys[]; startswith("hyva-themes/") or . == "loki-checkout/magento2-hyva")' composer.json)
if [[ ${module,,} == *hyva* || $requires_hyva == true ]]; then
  # Even unqualified specs for this module need a Hyva installation.
  [[ $theme == hyva ]] || exit 0
  filter='/Test/Playwright/'
elif [[ $theme == hyva ]]; then
  filter='/Test/Playwright/.*hyva'
else
  filter='/Test/Playwright/(?!.*hyva)'
fi

[[ -d Test/Playwright ]] || exit 0
while IFS= read -r -d '' spec; do
  if [[ $filter == '/Test/Playwright/' || ( $theme == hyva && ${spec,,} == *hyva* ) || ( $theme == luma && ${spec,,} != *hyva* ) ]]; then
    echo "$filter"
    break
  fi
done < <(find Test/Playwright -name node_modules -prune -o -type f -name '*.spec.ts' -print0)

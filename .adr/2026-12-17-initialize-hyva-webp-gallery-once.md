# Initialize the Hyvä WebP gallery once per page

- Date: 2026-12-17
- Status: Accepted

## Context
Hyvä can reinsert inline scripts when replacing cart markup. Re-evaluating the WebP gallery additions redeclared global lexical bindings and raised a JavaScript error.

## Decision
Scope gallery internals to the script and use the existing globally accessible `yireoWebp2ReplaceImage` helper as the initialization guard. Keep the inline CSP hash in sync with the rendered script.

## Consequences
Reloading the script in the same document no longer raises a redeclaration error or attaches duplicate event listeners. Fresh documents still register the handlers.

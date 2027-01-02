# AGENTS.md — QuickCreate

FacturaScripts plugin (2025+, PHP 8.1+) that adds "create" buttons to document and accounting
entry forms: a product from a sales or purchase document, and an account or subaccount from an
accounting entry. `CLAUDE.md` only imports this file.

## How it fits together

| Path | Purpose |
|---|---|
| `Init.php` | Registers one extension per document controller |
| `Extension/Controller/*.php` | One empty class per controller; each uses `QuickCreateTrait` |
| `Trait/QuickCreateTrait.php` | Loads the CSS and JS only if the user may create what the form offers |
| `Assets/JS/QuickCreate.js` | Buttons, modals and requests. Plain JavaScript, no build step |
| `Controller/QuickCreateAction.php` | JSON endpoint; `privateCore()` dispatches on `action` |
| `multicompany.json` | Actions that the MultiCompany plugin treats as scoped to a company |
| `Translation/` | `es_ES.json` and `en_EN.json` |

To support another document, add its extension class and register it in `Init.php`. To add an
action, add its case in `privateCore()`, its permission check and its entry in `multicompany.json`.

## Rules

- Every action checks its own permissions with `$this->user->can(...)` before reading or writing.
  Hiding the button is not access control.
- With MultiCompany enabled, exercises, warehouses and accounts stay inside the user's company.
  Use `companyId()`, `openExercise()` and `warehouseConditions()` instead of new queries.
- Report errors with `reject()`: HTTP status plus `{"ok": false, "message": …}`, translated.
- Build conditions with `Where::eq()` and similar, never by concatenating SQL.
- Every visible text is a translation key present in both language files.
- Reuse the FacturaScripts models through `FacturaScripts\Dinamic\...` and never modify the core.
- Code and comments in English. PSR-12, 120 characters per line, short arrays, single quotes.
- Keep changes small and existing behavior intact, and update the tests of what you touch.

## Commands

The PHP commands need Docker and start the containers themselves.

```bash
make upd         # http://localhost:8083
make format      # PHP CS Fixer, rewrites files
make lint        # PHPCS, must be clean
make test        # PHPUnit inside the container
make lint-js     # Biome
make test-js     # node --test
make package VERSION=2   # ZIP with git archive; the version is an integer
```

PHP tests are in `Test/main/` and JavaScript tests in `Test/js/`. CI runs them on PHP 8.1–8.5 and
requires 90 % coverage. The ZIP leaves out what `.gitattributes` marks `export-ignore`: add any new
development file there.

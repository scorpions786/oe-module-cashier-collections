# Cashier Collections Reconciliation Module

An OpenEMR 8.x custom module for recording end-of-day cashier drawer counts and reconciling them against active posted patient payments (`ar_activity` / `ar_session`).

## Features
- Configurable currency denominations via the `oe_cashier_denominations_json` global (supports decimal currencies such as BHD as well as USD, EUR, SAR, etc.).
- Server-side calculation of cash totals from denomination quantities.
- Live `facility` and `users` selectors (no hardcoded clinic names).
- Automatic comparison of **Actual Counted** vs **Expected Posted AR Payments** (`aa.deleted IS NULL`, split into cash, card, and other) with variance highlighting.
- Formula-safe CSV export and print view.
- Registers under **Reports â†’ Financial â†’ Daily Cashier Collections**.

## Security & ACLs
- Read access & CSV export require `acct` / `rep`.
- Create, edit, and delete actions require `acct` / `bill`.
- All state-changing requests require a valid CSRF token (`CsrfUtils` + `SessionWrapperFactory`).
- All database access uses parameterized `QueryUtils` queries.
- All rendered values are escaped with `text()`, `attr()`, `js_escape()`, and `xlt()`.

## Installation
1. Place this directory under `interface/modules/custom_modules/oe-module-cashier-collections`.
2. In OpenEMR, open **Modules â†’ Manage Modules â†’ Unregistered**.
3. Register, install, and enable **Cashier Collections Reconciliation**.
4. Optionally configure `oe_cashier_denominations_json`, e.g.:
   ```json
   [
     {"key": "n_20", "label": "20 Notes", "value": 20},
     {"key": "n_10", "label": "10 Notes", "value": 10},
     {"key": "n_5", "label": "5 Notes", "value": 5},
     {"key": "n_1", "label": "1 Notes", "value": 1},
     {"key": "n_05", "label": "0.500 Notes", "value": 0.5},
     {"key": "coins", "label": "Coins (Amount)", "value": 1}
   ]
   ```
## Contributors
- [scorpions786](https://github.com/scorpions786)
- [Surdok](https://github.com/Surdok)

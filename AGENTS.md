# AGENTS.md — how to work in this repository

These rules keep context small and changes safe. They are written for AI agents (and humans) working on **Souq Gaza**.

## 1. Orient before you read

Before any large task, read the generated concept map — it is far cheaper than opening many files:

1. `docs/PROJECT_MAP.md` — layers, domain model, order lifecycle, panels, AJAX endpoints, file finder.
2. If more detail is needed, query the local knowledge graph instead of grepping:

```powershell
# graphify is installed at %USERPROFILE%\.local\bin (already on the user PATH)
graphify query "how does delivery assignment work" --budget 1200
graphify explain Order
graphify path "CheckoutService" "DeliveryAssignment"
graphify god-nodes --top 15
```

3. Only then open the specific files the graph points to.

> Graph artifacts live in `graphify-out/` (git-ignored):
> `graph.html` (interactive), `ARCHITECTURE.html` (call-flow diagrams), `GRAPH_REPORT.md`, `graph.json`.

## 2. Keep the graph fresh after code changes

```powershell
graphify update .                    # AST only — free, no API keys
graphify cluster-only . --no-label   # refresh graph.json + report + graph.html
```

Run this after finishing a feature (not after every file save), then commit only source/docs — `graphify-out/` is ignored.

## 3. Stack & commands

- **Stack:** Laravel 12 · Filament 4 (admin/vendor/delivery/company panels) · Livewire 3 · Tailwind 4 · MySQL.
- **Install/build:** `composer install`, `npm install`, `npm run build`.
- **Database:** `php artisan migrate --seed` (MySQL: `multistore`).
- **Tests:** `php artisan test` — keep all tests green (feature tests run on SQLite `:memory:`, production on MySQL).
- **Serve:** `php artisan serve --port=8000`.

## 4. Conventions

- Money is displayed with `App\Support\Money::format()` (renders `شيكل`; Cairo lacks `₪`).
- Orders: one invoice per vendor, numbers `INV-000001`, statuses in `App\Models\Order`.
- Delivery: company assigned by zone → driver assigned when the vendor marks the order **ready**
  (`App\Services\DeliveryAssignment`).
- AJAX endpoints return JSON and update the UI without reloads (cart, favorites, ratings, tracking).
- UI text is Arabic/RTL; keep the design system in `resources/css/marketplace.css`.

## 5. Before finishing a task

1. `php artisan test` passes.
2. `npm run build` if CSS/JS/views changed.
3. Update `docs/PROJECT_MAP.md` only when architecture changes.
4. Never commit `.env`, credentials, `vendor/`, `node_modules/`, or `graphify-out/`.

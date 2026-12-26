# 🗺️ Souq Gaza — Project Concept Map

> A one-page mental model of the codebase, generated with **graphify** (local AST extraction, no API keys) and kept in sync with the repository.
> **Use this file before reading source files** — it is the cheapest way to orient an agent (or a new developer) in this project.

- **Graph stats:** 1,323 nodes · 2,767 edges · 118 communities · 99% EXTRACTED
- **God nodes:** `Order` (108 edges) → `User` (71) → `VendorProfile` (44) → `DeliveryProfile` (42) → `Product` (37)
- **Generated artifacts:** `graphify-out/` (local, git-ignored)
  - `graph.html` — interactive graph (search, communities, drag)
  - `ARCHITECTURE.html` — 16 Mermaid call-flow diagrams
  - `GRAPH_TREE.html` — collapsible file/symbol tree
  - `GRAPH_REPORT.md` — hubs, communities, suggested questions
  - `graph.json` — persistent graph for queries (`graphify query`)

---

## 1. What the system is

Multi-vendor marketplace (Gaza) built with **Laravel 12 + Filament 4 + Livewire 3 + Tailwind 4 + MySQL**.
Arabic RTL, mobile-first. One cart is split into **one order/invoice per vendor**; delivery is priced by
the *(customer zone, vendor zone)* pair; payment is a simulated **Jawwal Pay** OTP flow.

```
Customer ──► Storefront (Blade + AJAX)
                │  cart → checkout (zone + fee) → Jawwal Pay → orders/tracking
                ▼
         Order per vendor ──► Vendor panel (prepare) ──► Delivery assignment ──► Driver panel
                │                     │                        │                      │
                └─────────────── notifications (DB) ◄──────────┴──────────────────────┘
```

---

## 2. Layers (where to look)

| Layer | Path | Responsibility |
|---|---|---|
| **HTTP / storefront** | `app/Http/Controllers` | Cart, Checkout, Payment, Orders, Stores, Favorites, StoreEngagement, Profile, Auth |
| **Domain services** | `app/Services` | `CartService`, `CheckoutService`, `DeliveryFeeCalculator`, `DeliveryAssignment` |
| **Models (god nodes)** | `app/Models` | `Order`, `User`, `VendorProfile`, `DeliveryProfile`, `Product`, `Cart`, `DeliveryCompany`, `DeliveryZone`, `StoreRating`, `SiteSetting` |
| **Admin panel** | `app/Filament/Resources` | Users, Vendors, Categories, Products, Orders, Delivery companies, Drivers, Site settings |
| **Vendor panel** | `app/Filament/Vendor` | Store orders + “تم تجهيز الطلب” action |
| **Delivery panel** | `app/Filament/Delivery` | Assigned orders, start/deliver |
| **Company panel** | `app/Filament/Company` | Company orders, assign driver |
| **Notifications** | `app/Notifications` | `NewOrderNotification`, `OrderAssignedToCompany`, `OrderAssignedToDriver`, `OrderReadyForPickupNotification`, `OrderStatusChanged` |
| **Order toasts** | `app/Livewire/OrderAlerts.php` | Recent role-specific alerts on the storefront and Filament panels |
| **Web Push** | `app/Listeners/QueueOrderPush.php`, `app/Jobs/SendWebPush.php`, `app/Services/WebPushSender.php` | Per-device encrypted notifications after commit, delivered via `public/order-push-sw.js` |
| **Support** | `app/Support` | `Money`, `RoleHome`, `Slug`, `DeliveryProfileSync` |
| **Views** | `resources/views` | `layouts/app`, `home`, `cart`, `checkout`, `orders/{index,invoice,tracking}`, `stores`, `favorites`, `profile`, `payment`, `partials/product-card` |
| **Design system** | `resources/css/marketplace.css` | Figma-derived tokens, responsive rules, motion layer |
| **Media** | `app/Filament/Forms/MediaUpload.php`, `app/Services/MediaOptimizationService.php` | WebP uploads, legacy migration via `media:convert-images`, video stories via `ProcessStoryVideoJob` |
| **Private documents** | `app/Console/Commands/SecureIdentityDocuments.php`, `RoleUpgradeController` | Private identity uploads, admin-only downloads and migration of legacy public copies |
| **Private chat attachments** | `app/Console/Commands/SecureChatAttachments.php`, `ConversationPolicy` | Participant-authorized image delivery and migration of legacy public attachments |
| **Routes** | `routes/web.php` | Storefront + AJAX endpoints + panels auto-registered by Filament |

---

## 3. Domain model (core relations)

```mermaid
erDiagram
    USER ||--o| VENDOR_PROFILE : owns
    USER ||--o| DELIVERY_PROFILE : "driver/manager"
    USER ||--o{ ORDER : places
    USER ||--o{ PUSH_SUBSCRIPTION : enables
    VENDOR_PROFILE ||--o{ PRODUCT : sells
    CART ||--o{ CART_ITEM : contains
    USER ||--|| CART : has
    ORDER ||--o{ ORDER_ITEM : contains
    ORDER }o--|| DELIVERY_COMPANY : "assigned to"
    ORDER }o--o| USER : "delivery driver"
    ORDER }o--|| DELIVERY_ZONE : "delivery zone"
    DELIVERY_COMPANY ||--o{ DELIVERY_PROFILE : employs
    DELIVERY_ZONE ||--o{ DELIVERY_RATE : "customer zone"
    VENDOR_PROFILE ||--o{ STORE_RATING : receives
    USER ||--o{ STORE_FAVORITE : saves
    USER ||--o{ FAVORITE : "product favorite"
```

**Delivery fee** (`delivery_rates`): same zone = 5, adjacent = 10, far = 15 ₪ — computed **per vendor** and summed.

---

## 4. Key flows

- Store hours and the optional Google Maps share link live on `VendorProfile`. Hours use `Asia/Gaza`, include opening and exclude closing, including overnight intervals. Empty hours allow orders all day. Both `CartService` and `CheckoutService` check availability.
- `PasswordCodeController` and `PasswordResetCodes` handle email password recovery with a ten-minute, single-use code, attempt limits and resend cooldown. `AccountAccessController` retains legacy reset links and signed email verification links. Registration sends a verification email. Unverified users can resend it from their account.

### Checkout → payment → orders
```mermaid
sequenceDiagram
    participant C as Customer
    participant CC as CheckoutController
    participant CS as CheckoutService
    participant DA as DeliveryAssignment
    participant P as PaymentController
    C->>CC: POST /checkout (zone, address, phone)
    CC->>CS: checkout(cart, data)
    CS->>CS: split per vendor + fee matrix
    CS->>CS: notify each vendor about their order
    CS->>DA: dispatch(order) to company and available driver
    CS-->>CC: orders[]
    CC-->>C: redirect /orders/{id}/pay
    C->>P: wallet → OTP (fixed per order)
    P-->>C: redirect /orders (status confirmed)
```

### Order lifecycle
```mermaid
stateDiagram-v2
    [*] --> pending_confirmation
    pending_confirmation --> confirmed
    confirmed --> preparing
    preparing --> ready_for_pickup : vendor marks prepared
    ready_for_pickup --> delivered : vendor verifies personal pickup code
    ready_for_pickup --> assigned : driver accepts
    ready_for_pickup --> out_for_delivery : driver starts
    assigned --> out_for_delivery
    out_for_delivery --> delivered
```

### Delivery assignment rules
1. Snapshot the store origin at checkout. DeliveryAssignment ranks eligible companies and drivers by route, availability, pickup area and optional distance. Express requires a confirmed fee. Personal pickup bypasses dispatch. Independent drivers can pass an en-route order at an adjacent-region meeting point through DeliveryHandoffs. Accepted handoffs accumulate fee shares, reported after delivery. See [delivery case study](DELIVERY_CASE_STUDY.md).
2. Reserve one active driver per order, preferring company drivers over independents. A driver with a pending, confirmed, preparing, ready, assigned or en-route order is busy. Notify the manager and tell the reserved driver to wait for the store.
3. On a change to `ready_for_pickup`, `Order` dispatches `OrderReadyForPickupEvent`. The discovered listener notifies the reserved driver or retries assignment. Only the selected driver gets pickup instructions. The manager receives a readiness update.
4. When a driver finishes or releases a task, `DeliveryAssignment::offerNextOrder` retries eligible unassigned orders after commit. Ready orders take priority over preparation and pending orders. Skip previous rejections.
5. `OrderAlerts` polls every five seconds for unread order notifications from the last two minutes while the page is active. It checks current ownership and status and deduplicates toasts across tabs. Filament keeps the notifications in the bell. Customers continue to receive status updates.
6. `NotificationSent` queues one push per subscribed device for vendor, manager and driver alerts. `OrderAlert::isCurrent` guards both toasts and push against stale assignments. Push jobs expire after five minutes. HTTP 404 and 410 responses, logout and account changes remove the affected subscription.

---

## 5. Panels & access

| Panel | URL | Gate |
|---|---|---|
| Admin | `/admin` | role `admin` (can also shop) |
| Vendor | `/vendor` | role `vendor` + active `vendor_profile` |
| Delivery | `/delivery` | role `delivery` + active driver profile |
| Company | `/company` | role `delivery_manager` + active profile + active company |

`App\Support\RoleHome` maps role → landing; `User::canAccessPanel()` enforces panel access.

---

## 6. AJAX endpoints (no page reload)

| Endpoint | Method | Used by |
|---|---|---|
| `/cart/add/{product}` | POST (JSON) | add-to-cart, badge + fly animation |
| `/cart/item/{item}` | PATCH (JSON) | quantity +/− |
| `/cart/item/{item}/remove` | POST | remove row |
| `/favorites/{product}` | POST (JSON) | product heart |
| `/store/{store}/favorite` | POST (JSON) | store heart |
| `/store/{store}/rate` | POST (JSON) | 1–5 stars |
| `/checkout/fees?zone_id=` | GET (JSON) | live delivery fee |
| `/orders/{order}/status` | GET (JSON) | live tracking poll (8 s) |
| `/account/push` | POST, DELETE | register or disconnect this browser |
| `/account/push/test` | POST | queue a test notification for this device |

---

## 7. Cheapest ways to answer questions (token savers)

Run from the project root (`graphify` is installed at `%USERPROFILE%\.local\bin`):

```powershell
$env:PATH = "$env:USERPROFILE\.local\bin;$env:PATH"

graphify query "how does delivery fee get calculated" --budget 1200
graphify explain Order
graphify path "CheckoutService" "DeliveryAssignment"
graphify affected "Order" --depth 2
graphify god-nodes --top 15
graphify cycles
```

- Prefer **`graphify query`** over grepping multiple files.
- Prefer **`graphify explain <Class>`** before opening a 500-line model/controller.
- After code changes, refresh for free:

```powershell
graphify update .              # AST only, no LLM/API cost
graphify cluster-only . --no-label   # refresh communities + report + HTML
```

> Graph built at commit `1b274519`; re-run `graphify update .` if `git rev-parse HEAD` differs.

---

## 8. Quick file finder

| Looking for… | Open |
|---|---|
| Cart math | `app/Services/CartService.php` |
| Checkout split + fees | `app/Services/CheckoutService.php`, `DeliveryFeeCalculator.php` |
| Company/driver assignment | `app/Services/DeliveryAssignment.php` |
| Order status + invoice numbers | `app/Models/Order.php` |
| Storefront layout (nav, toast, modal) | `resources/views/layouts/app.blade.php` |
| Home sections | `resources/views/home.blade.php` |
| Product card | `resources/views/partials/product-card.blade.php` |
| Design tokens/motion | `resources/css/marketplace.css` |
| Panel access rules | `app/Models/User.php` (`canAccessPanel`) |
| Role landing | `app/Support/RoleHome.php` |

---

*Generated with [graphify](https://github.com/Graphify-Labs/graphify) v0.9.125 — code-only mode (local AST, zero API tokens).*

### Storefront editing, favorites and offline browsing
- Owner-only POST /store/{vendorProfile:slug}/manage → StoreManagementController. The dialog in stores/manage uses the same VendorSection, Product and Story rows as the vendor panel.
- Product events → CatalogUpdate → database, OrderAlerts and optional Web Push. Store favorites receive new listings, product favorites receive price changes.
- resources/js/offline.js stores public catalog fields and small previews locally. public/order-push-sw.js falls back to public/offline.html only on public catalog navigation failures. Never cache authenticated HTML, chat or writes.

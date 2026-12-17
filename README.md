# Cofecup Backend API

RESTful JSON API powering the **Cofecup** specialty coffee ordering and coffee shop management platform. Built with Laravel 13, PHP 8.3+, and Laravel Sanctum, it serves public coffee shop discovery, customer pickup ordering with server-side quote previews and one-tap reordering, and multi-shop owner management.

Companion frontend repository: **[BSIT-G-Coders/Coffeecup-Fe](https://github.com/BSIT-G-Coders/Coffeecup-Fe)**

---

## Tech Stack

| Layer | Technology |
| --- | --- |
| Language | PHP `^8.3` (developed on PHP 8.4) |
| Framework | Laravel Framework `^13.17` |
| Authentication | Laravel Sanctum `^4.0` (Bearer personal access tokens) |
| Database | PostgreSQL (`pgsql` default in `.env.example`) / SQLite `:memory:` for tests |
| Testing | Pest `^5.3` + `pest-plugin-laravel ^5.0` |
| Code Formatting | Laravel Pint `^1.27` |
| Tooling | Laravel Tinker `^3.0`, Laravel Pail `^1.2.5`, Vite |

---

## Architecture & Project Structure

The backend follows a clean layered architecture:

`Routes (routes/api.php)` → `API Controllers (app/Http/Controllers/Api)` → `Form Requests (app/Http/Requests)` → `Services (app/Services)` → `Models (app/Models)` / `Enums (app/Enums)` / `Support (app/Support)`

```text
backend/
├── app/
│   ├── Enums/
│   │   └── OrderStatus.php              # Order lifecycle enum & state transition rules
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Controller.php
│   │   │   └── Api/
│   │   │       ├── AuthController.php           # Register, login, profile (/me), logout
│   │   │       ├── FeedController.php           # Public coffee shop discovery feed
│   │   │       ├── CoffeeshopController.php     # Owner coffee shop CRUD
│   │   │       ├── ProductController.php        # Owner menu product CRUD
│   │   │       ├── OrderController.php          # Customer orders, summary, preview, cancel, reorder
│   │   │       └── CoffeeShopOrderController.php # Shop-scoped incoming order queue & status updates
│   │   └── Requests/
│   │       ├── CoffeeShopRequest.php            # Shop authorization & payload/image validation
│   │       ├── ProductRequest.php               # Product ownership authorization & validation
│   │       ├── OrderRequest.php                 # Single-shop order items & notes validation
│   │       └── UpdateOrderStatusRequest.php     # Shop-scoped order status transition validation
│   ├── Models/
│   │   ├── User.php
│   │   ├── CoffeeShops.php
│   │   ├── Product.php
│   │   ├── Order.php
│   │   └── OrderItem.php
│   ├── Providers/
│   │   └── AppServiceProvider.php       # Defines `auth` rate limiter
│   ├── Services/
│   │   ├── AuthService.php              # User registration, credential check, token issuance/revocation
│   │   ├── FeedService.php              # Public shop search/city filtering & menu loading
│   │   ├── CoffeeShopService.php        # Shop queries & image lifecycle management
│   │   ├── ProductService.php           # Product queries & image lifecycle management
│   │   └── OrderService.php             # Pricing, checkout preview, summary, reorder, locking updates
│   └── Support/
│       └── LocalImageStorage.php        # Public disk upload & cleanup helper
├── bootstrap/
│   └── app.php                          # API JSON exception rendering & 401 guest handling
├── config/                              # Standard Laravel config files (sanctum, filesystems, database, etc.)
├── database/
│   ├── factories/
│   │   ├── UserFactory.php
│   │   ├── OrderFactory.php
│   │   └── OrderItemFactory.php
│   ├── migrations/                      # Users, cache, jobs, Sanctum tokens, shops, products, orders, order_items
│   └── seeders/
│       └── DatabaseSeeder.php           # Demo users, 3 specialty shops, and 13 menu items
├── routes/
│   ├── api.php                          # All 26 `/api/*` routes
│   ├── console.php
│   └── web.php
├── tests/
│   ├── Pest.php
│   ├── TestCase.php
│   ├── Unit/ExampleTest.php
│   └── Feature/
│       ├── AuthApiTest.php
│       ├── CoffeeShopApiTest.php
│       ├── ExampleTest.php
│       ├── FeedApiTest.php
│       ├── ImageUploadApiTest.php
│       ├── OrderApiTest.php
│       └── ProductApiTest.php
├── composer.json
├── phpunit.xml
└── .env.example
```

### Cross-Cutting API Behavior

- **Unconditional JSON responses (`bootstrap/app.php`)**:
  - `$exceptions->shouldRenderJsonWhen(...)` forces JSON error payloads for every `api/*` request regardless of the `Accept` header.
  - `$middleware->redirectGuestsTo(...)` returns `null` for JSON-expecting requests so unauthenticated API calls receive a clean `401` JSON response instead of redirecting to `/login`.
- **Auth Rate Limiting (`app/Providers/AppServiceProvider.php`)**:
  - The `throttle:auth` middleware limits `/api/auth/register` and `/api/auth/login` to **5 requests per minute**, keyed by lowercased/transliterated `email|ip`.

---

## Database Schema & Relationships

```mermaid
erDiagram
    User ||--o{ CoffeeShops : "owns"
    User ||--o{ Order : "places"
    CoffeeShops ||--o{ Product : "offers"
    CoffeeShops ||--o{ Order : "receives"
    Order ||--o{ OrderItem : "contains"
    Product ||--o{ OrderItem : "referenced by (nullable)"

    User {
        bigint id PK
        string name
        string email UK
        string password
    }
    CoffeeShops {
        bigint id PK
        bigint user_id FK
        string name
        text description
        string phone
        string email
        string website
        text image_url
        string city
        string address
    }
    Product {
        bigint id PK
        bigint coffee_shop_id FK
        string name
        text description
        decimal price
        text image_url
    }
    Order {
        bigint id PK
        string order_number UK
        bigint user_id FK
        bigint coffee_shop_id FK
        string status
        decimal total_amount
        text notes
    }
    OrderItem {
        bigint id PK
        bigint order_id FK
        bigint product_id FK
        string product_name
        decimal unit_price
        int quantity
        decimal subtotal
    }
```

### Table Highlights & Indexes

- **`users`**: Standard Laravel user table with `email` unique index and hashed `password` cast.
- **`personal_access_tokens`**: Laravel Sanctum table storing hashed API tokens.
- **`coffee_shops`**:
  - `user_id` foreign key (`cascadeOnDelete`) with an explicit index.
  - `description` (`text`), `image_url` (`text`, nullable), `phone`, `email`, `website` (all nullable), `city`, `address`.
- **`products`**:
  - `coffee_shop_id` foreign key (`cascadeOnDelete`) with an explicit index.
  - `name`, `description` (`text`, nullable), `price` (`decimal(8, 2)`), `image_url` (`text`, nullable).
- **`orders`**:
  - `order_number` unique string formatted as `ORD-YYYYMMDD-XXXXXX` via `Order::generateOrderNumber()`.
  - `user_id` and `coffee_shop_id` foreign keys (`cascadeOnDelete`).
  - `status` (`string`, default `'pending'`, cast to `App\Enums\OrderStatus`).
  - `total_amount` (`decimal(12, 2)`), `notes` (`text`, nullable).
  - Composite indexes on `['user_id', 'created_at']` and `['coffee_shop_id', 'status', 'created_at']`.
- **`order_items`**:
  - `order_id` foreign key (`cascadeOnDelete`, indexed) and `product_id` nullable foreign key (`nullOnDelete`, indexed).
  - Stores historical snapshots (`product_name`, `unit_price` `decimal(8, 2)`, `quantity`, `subtotal` `decimal(12, 2)`) so past receipts remain accurate if a product is edited or deleted later.

---

## Order Lifecycle & Business Logic

### Status State Machine (`App\Enums\OrderStatus`)

Supported statuses: `pending`, `preparing`, `ready`, `completed`, `cancelled`.

- **Shop Owner Transitions (`canTransitionTo`)**:
  - `pending` → `preparing` or `cancelled`
  - `preparing` → `ready` or `cancelled`
  - `ready` → `completed` or `cancelled`
  - `completed` & `cancelled` → terminal (no further transitions allowed)
- **Customer Cancellation (`canBeCancelledByCustomer`)**:
  - Customers may cancel an order **only** while its status is `pending`.
- **Concurrency Safety**:
  - Both `OrderService::cancelByCustomer()` and `OrderService::updateStatus()` wrap state checks and updates inside `DB::transaction()` with row-level `lockForUpdate()`.

### Server-Side Pricing, Preview & Reorder

- **Single-Shop Order Validation (`OrderRequest`)**:
  - Requires `coffee_shop_id` and `items` (1–50 items).
  - Enforces `distinct` product IDs, ensures every `product_id` belongs to the selected `coffee_shop_id`, and validates `quantity` between `1` and `100`.
  - Optional `notes` up to `1000` characters.
- **Authoritative Total Calculation (`OrderService::buildOrderSummary`)**:
  - Calculates line subtotals and order totals in integer cents from live database product prices to prevent client tampering and floating-point drift.
- **Checkout Preview (`POST /api/orders/preview`)**:
  - Computes `subtotal_amount`, `pickup_fee` (`"0.00"`), `total_amount`, itemized subtotals, `estimated_prep_minutes`, and parses `[Pickup ...]` prefix tags from `notes` into `pickup_window` and `barista_notes`.
  - Prep-time formula:
    - `min = min(35, 4 + max(0, itemCount - 1) * 2)`
    - `max = min(45, min + 4)`
- **Live-Price Reorder (`POST /api/orders/{order}/reorder`)**:
  - Re-evaluates a historical order against current catalog items for the same coffee shop, returning available items priced at current rates (`items`) alongside any removed or mismatched items (`unavailable_items`).

---

## API Endpoints Reference

All API routes are defined in `routes/api.php` (26 routes total). Laravel also exposes the built-in health check endpoint at `GET /up`.

### Authentication & User

| Method | Endpoint | Auth / Middleware | Description & Payload |
| --- | --- | --- | --- |
| `POST` | `/api/auth/register` | `throttle:auth` | Validates `name`, `email` (unique), `password` (`min:8`, `confirmed`). Returns `201` with `{ access_token, token_type: "Bearer" }`. |
| `POST` | `/api/auth/login` | `throttle:auth` | Validates `email`, `password`. Returns `200` with `{ access_token, token_type: "Bearer" }` or `401` on invalid credentials. |
| `GET` | `/api/me` | `auth:sanctum` | Returns the authenticated `User` record. |
| `POST` | `/api/logout` | `auth:sanctum` | Deletes the current Sanctum access token and returns `204`. |

### Public Discovery Feed

| Method | Endpoint | Auth | Description & Query Parameters |
| --- | --- | --- | --- |
| `GET` | `/api/feed/coffee-shops` | Public | Paginated list (15/page) of coffee shops with `products` and `products_count`. Supports `search` (case-insensitive match across shop `name`, `city`, `address`, `description`, or product `name`) and `city` (exact case-insensitive match). |
| `GET` | `/api/feed/coffee-shops/{coffeeShop}` | Public | Single coffee shop with its `products` (newest first) and `products_count`. |

### Coffee Shop Management (Owner-Scoped)

| Method | Endpoint | Auth | Description & Payload |
| --- | --- | --- | --- |
| `GET` | `/api/coffee-shops` | `auth:sanctum` | Paginated list (10/page) of shops owned by the authenticated user. |
| `POST` | `/api/coffee-shops` | `auth:sanctum` | Creates a shop. Required: `name`, `description`, `city`, `address`. Optional: `phone`, `email`, `website`, `image_url`, or `image` file (`jpg,jpeg,png,webp`, max 5 MB). |
| `GET` | `/api/coffee-shops/{coffee_shop}` | `auth:sanctum` | Returns a single owned shop (`403` if owned by another user). |
| `PUT` / `PATCH` | `/api/coffee-shops/{coffee_shop}` | `auth:sanctum` | Updates an owned shop. When uploading a multipart `image`, send `POST` with `_method=PUT`. |
| `DELETE` | `/api/coffee-shops/{coffee_shop}` | `auth:sanctum` | Deletes an owned shop, cascades its products/orders, and removes stored local shop/product images. Returns `204`. |

### Product Management (Owner-Scoped)

| Method | Endpoint | Auth | Description & Payload |
| --- | --- | --- | --- |
| `GET` | `/api/products` | `auth:sanctum` | Paginated list (20/page) of products across the owner's shops. Optional query filter: `coffee_shop_id`. |
| `POST` | `/api/products` | `auth:sanctum` | Creates a product. Required: `name`, `price` (`0`–`999999.99`), `coffee_shop_id` (must belong to user). Optional: `description`, `image_url`, or `image` file (`jpg,jpeg,png,webp`, max 5 MB). |
| `GET` | `/api/products/{product}` | `auth:sanctum` | Returns a single product owned by the user (`403` otherwise). |
| `PUT` / `PATCH` | `/api/products/{product}` | `auth:sanctum` | Updates a product. Supports `POST` with `_method=PUT` for multipart `image` uploads. |
| `DELETE` | `/api/products/{product}` | `auth:sanctum` | Deletes a product and cleans up its local uploaded image. Returns `204`. |

### Customer Orders

| Method | Endpoint | Auth | Description & Payload |
| --- | --- | --- | --- |
| `GET` | `/api/orders` | `auth:sanctum` | Paginated list (10/page) of the customer's orders. Supports `status`, `coffee_shop_id`, and `search` (matches `order_number`, shop `name`, or item `product_name`). |
| `GET` | `/api/orders/summary` | `auth:sanctum` | Returns aggregate counts (`total_count`, `active_count`, `completed_count`, `cancelled_count`) and `total_spent` (excluding cancelled orders). |
| `POST` | `/api/orders/preview` | `auth:sanctum` | Returns authoritative quote (`subtotal_amount`, `pickup_fee`, `total_amount`, `estimated_prep_minutes`, `pickup_window`, `barista_notes`, itemized breakdown). |
| `POST` | `/api/orders` | `auth:sanctum` | Places a new order (`status: "pending"`). Returns `201` with `coffeeShop` and `items.product`. |
| `GET` | `/api/orders/{order}` | `auth:sanctum` | Returns order details if the user is either the ordering customer or the coffee shop owner. |
| `PATCH` | `/api/orders/{order}/cancel` | `auth:sanctum` | Cancels a customer's own `pending` order (returns `422` for non-pending orders). |
| `POST` | `/api/orders/{order}/reorder` | `auth:sanctum` | Prepares a reorder payload using live product prices and flags any `unavailable_items`. |

### Coffee Shop Owner Order Queue (Scoped Binding)

| Method | Endpoint | Auth | Description & Payload |
| --- | --- | --- | --- |
| `GET` | `/api/coffee-shops/{coffee_shop}/orders` | `auth:sanctum` | Paginated list (10/page) of orders for an owned shop. Optional filter: `status`. |
| `GET` | `/api/coffee-shops/{coffee_shop}/orders/{order}` | `auth:sanctum` | Returns a single order belonging to the specified shop (`404` if not scoped to shop, `403` if not owner). |
| `PUT` / `PATCH` | `/api/coffee-shops/{coffee_shop}/orders/{order}` | `auth:sanctum` | Transitions order `status` according to `OrderStatus::canTransitionTo()`. |

---

## Image Uploads & Storage

`App\Support\LocalImageStorage` manages image uploads for coffee shops and products:

- Uploaded `image` files (`jpg`, `jpeg`, `png`, `webp`, max 5 MB) are saved to Laravel's `public` disk under `coffee-shops/` or `products/`.
- Stored URLs are generated as `{baseUrl}/storage/{path}` using the active request scheme and host.
- When an image is replaced or a shop/product is deleted, `LocalImageStorage::deleteIfLocal()` safely removes the corresponding file under `/storage/` on the `public` disk (while ignoring external `http(s)` URLs and rejecting path traversal).
- Ensure `php artisan storage:link` is run in local development so `/storage/*` assets are publicly served.

---

## Getting Started (Local Development)

### Prerequisites

- PHP `8.3+` (with `pdo_pgsql` / `pdo_sqlite`, `mbstring`, `fileinfo`, `openssl`)
- Composer
- PostgreSQL (or SQLite for quick local evaluation)
- Node.js & npm (optional, for running `composer dev` with `concurrently` and Vite)

### Setup

1. **Clone and install dependencies**:
   ```bash
   git clone https://github.com/BSIT-G-Coders/CoffeeCup-BE.git
   cd CoffeeCup-BE
   composer install
   ```

2. **Configure environment**:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Update `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env` (defaults to `pgsql` on `127.0.0.1:5432`, database `backend`).

3. **Link storage, migrate, and seed demo data**:
   ```bash
   php artisan storage:link
   php artisan migrate --seed
   ```

   You can also bootstrap dependencies, `.env`, migrations, and frontend build in one step with:
   ```bash
   composer setup
   ```

4. **Start the development server**:
   - Standard local server:
     ```bash
     php artisan serve
     ```
   - LAN-accessible server (required when testing with Expo Go on a physical mobile device):
     ```bash
     php artisan serve --host=0.0.0.0 --port=8000
     ```
   - Full dev stack (HTTP server + queue listener + Vite):
     ```bash
     composer dev
     ```

### Seeded Demo Data (`DatabaseSeeder`)

Running `php artisan migrate --seed` (or `php artisan db:seed`) creates:

- **Demo Accounts** (password for all: `password`):
  - `owner@cofecup.test` — Marco Reyes (owns the seeded coffee shops)
  - `customer@cofecup.test` — Clara Santos
  - `test@example.com` — Test User
- **Seeded Coffee Shops & Menus**:
  - **Kape Distrito** (Manila) — 4 items (*Spanish Latte*, *Dirty Horchata*, *Benguet Pour Over*, *Burnt Basque Cheesecake*)
  - **Roast & Ritual** (Cebu) — 4 items (*Iced Oat Matcha*, *Espresso Tonic*, *Flat White*, *Almond Croissant*)
  - **Solana Espresso Bar** (Makati) — 5 items (*Sea Salt Caramel Latte*, *Cold Brew Reserve*, *Cortado*, *Cinnamon Brioche Bun*, *Matcha Cream Puff*)

---

## Testing & Code Quality

### Automated Tests (Pest)

`phpunit.xml` is preconfigured to run tests against an in-memory SQLite database (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`).

```bash
php artisan test
# or
vendor/bin/pest
```

Feature test suites under `tests/Feature/`:
- `AuthApiTest.php` — registration, login, `/api/me`, logout, validation, and rate limiting
- `FeedApiTest.php` — public shop listing, `search`/`city` filtering, pagination, and single-shop details
- `CoffeeShopApiTest.php` — owner-scoped CRUD and authorization boundaries
- `ProductApiTest.php` — product CRUD, `coffee_shop_id` filtering, and cross-owner restrictions
- `OrderApiTest.php` — order placement, quote preview, summary stats, search, cancellation, reorder, and shop-owner status transitions
- `ImageUploadApiTest.php` — multipart uploads, updates, and local storage file cleanup on delete

### Code Formatting (Laravel Pint)

```bash
vendor/bin/pint
```

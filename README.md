# Search Flow

Product search over **1,000,000 rows**: typo tolerant, ranked, and fast. Built with Laravel and OpenSearch.

MySQL stays the source of truth. OpenSearch holds a copy of the products built for searching, and a queue keeps that copy up to date.

> **New to OpenSearch?** It is a search engine you run next to your database. You copy your data into it, and it answers "which products best match the words this customer typed?" far better than SQL can. It is the open source fork of Elasticsearch, so anything you read about Elasticsearch applies here too.

## 1. The problem

A shop has a million products. A customer types `cofee` and expects coffee makers, best match first, instantly.

Written in SQL, the search looks like this:

```sql
SELECT * FROM products WHERE name LIKE '%cofee%'
```

It returns **zero rows**, after reading **every row in the table**. Three separate things are wrong with it.

**1. It cannot rank.** `LIKE` answers yes or no. It has no way to say that one product matches better than another, so results come back in whatever order the table happens to hold them.

**2. It cannot handle typos.** `cofee` finds nothing. Neither does `café` when the row says `cafe`. Real customers type both.

**3. It is expensive.** Every search reads all million rows, using the same database CPU and connections that every other query in the app needs. Search traffic is spiky, so a busy search moment slows down everything else.

Adding an index does not help. A B-tree index can only jump to a known prefix, so it cannot serve `%term%` where the match may start anywhere in the middle. And no SQL index gives you relevance scoring at all.

## 2. Design decisions

Searching and storing data are two different jobs, so they get two different stores.

* **MySQL** keeps the truth: orders, stock, prices, anything that must be correct.
* **OpenSearch** keeps a *copy* shaped for search.

The copy is shaped differently on purpose. MySQL stores rows and looks them up by id. OpenSearch stores an **inverted index**: a list that goes from each word back to the products containing it, the same way the index at the back of a book goes from a word to page numbers. That is what makes "find every product mentioning coffee, best match first" fast instead of a full scan.

Which raises the real question: **how does the copy stay correct?**

### Not during the request

The tempting version writes to OpenSearch right after saving:

```php
$product->save();
$openSearch->index($product);   // (wrong)
```

Two problems. A slow cluster now makes every product save slow. And if OpenSearch is down, the request fails *after* MySQL already committed, so the row exists but the response says it does not.

### Announce, then catch up

Instead the write announces what happened and moves on:

```
save to MySQL  ->  fire an event  ->  queue a job  ->  job writes to OpenSearch
```

The request returns as soon as MySQL commits. A **queue worker**, a separate `php artisan queue:work` process running in the background, picks the job up a moment later and does the indexing.

### Jobs carry an id, not the data

This is the one idea the whole design rests on.

```php
IndexProductJob::dispatch($product->id);   // (correct)
IndexProductJob::dispatch($product);       // (wrong)
```

A job carrying the product data is carrying a snapshot taken when the event fired. By the time the job runs, that snapshot may already be out of date.

Carrying only the id means the job asks a fresh question when it runs: *what should the index say about product 42 right now?* It reads the answer from MySQL.

That gives three things for free:

| | Why |
|---|---|
| **One job for create, update and delete** | The row is either there (index it) or gone (remove it) |
| **Safe to retry** | Running twice writes the same current state twice |
| **Safe to run out of order** | A late job writes today's data, not yesterday's |

### What we give up

The index is **eventually consistent**: the two stores agree, but not at the same instant. A new product becomes searchable a second or two after it is saved, rather than immediately. For search, that is fine.

It is also why the product detail endpoint reads MySQL directly. When someone opens one specific product, they get the real row.

## 3. How it fits together

```mermaid
flowchart LR
    A[Admin CRUD] --> M[(MySQL)]
    A -. "ProductCreated / Updated / Deleted" .-> Q[Queue]
    Q --> J[IndexProductJob]
    J -- "reads the current row" --> M
    J --> O[(OpenSearch)]
    S["GET /api/products?search="] --> SS[SearchService] --> O
    V["GET /api/products/{id}"] --> M
    V -. "one view per viewer per day" .-> H[SyncSearchHitsJob] --> J
```

Three paths, each touching only what it needs:

| Path | What happens | Touches MySQL? |
|---|---|---|
| **Write** | Save, fire event, listener queues `IndexProductJob`, job re-reads the row and writes the document | yes, once |
| **Search** | `SearchService` queries OpenSearch and builds `Product` objects from the returned documents | **no** |
| **Detail** | Read the row, then queue a popularity bump (one per viewer per day) | yes, once |

The search path issuing **zero database queries** is the whole point, and a test asserts exactly that.

## 4. The code

```
app/
├── Models/Product.php                 # the row, plus toSearchArray() (the document shape)
├── Events/                            # ProductCreated / Updated / Deleted, each carries only an id
├── Listeners/SyncProductSearchIndex   # any product event -> queue the indexing job
├── Jobs/
│   ├── IndexProductJob.php            #   the only place a product document is written
│   └── SyncSearchHitsJob.php          #   count a view, then ask for a refresh
├── Observers/ProductObserver.php      # drops the cached product count after a write
├── Services/
│   ├── OpenSearchService.php          # the only class that talks to the cluster
│   ├── SearchService.php              # what to ask the cluster: query, ranking, paging
│   └── ProductService.php             # view de-duplication + the cached row count
├── Support/MediaHandler.php           # image upload / update / delete
└── Http/Controllers/Api/              # thin HTTP layer (public + Admin/)
```

There are two services for OpenSearch because they answer different questions. `SearchService` decides *what to ask*: which fields, how to rank, how to page. `OpenSearchService` knows *how to talk to the cluster*: index names, mappings, bulk requests. Changing the ranking means opening one file, changing search engines means opening the other.

## 5. Ranking

Browsing with no search term is simply alphabetical. Ranking starts once there is a term:

```
ORDER BY sponsored DESC, _score DESC

_score = text relevance x log(2 + 0.5 x search_hits)
```

`_score` is OpenSearch's own relevance number for a result: higher means the document matched the query better.

**Sponsored products are sorted to the top, not given a score bonus.** A bonus can be beaten by a very popular normal product, so the placement you sold is not guaranteed. Sorting guarantees it. And because the sort runs after matching, an unrelated ad still never appears for a search it does not match.

**Text relevance** comes from a `multi_match` over `name^5, description^2, category^1`. The `^` is a weight, so a match in the name counts five times a match in the category. `fuzziness: AUTO` lets a word match when it is a character or two off, which is what makes `ipone` find `iphone`.

**Popularity** (`search_hits`) is multiplied into the score. It is log damped, meaning growth slows as the number climbs, so one viral product cannot bury a better match.

The modifier is `log2p` rather than `log1p` for a specific reason: `log1p(0)` is `0`, and multiplying by zero would push every never viewed product to the bottom in one flat tie.

### Deep pages stop at 10,000

OpenSearch refuses `from + size` beyond `max_result_window` (10,000 by default). It returns an error, not an empty page.

So `SearchService` clamps the request and caps the reported total, which means the paginator never advertises a page that would fail. Ask for page 500 and you get an empty page instead of a 500.

Nobody paginates to result 10,000 anyway. If they did, the answer is a cursor (`search_after`), not a bigger window.

## 6. Keeping the index in sync

| | When | How |
|---|---|---|
| **Incremental** | every write | event, job, one document |
| **Full rebuild** | automatically, every night at 02:00 | scheduled in `routes/console.php` |

Incremental indexing does the day to day work. The full rebuild is the safety net, and nobody runs it by hand:

```php
// routes/console.php
Schedule::command('search:index')->dailyAt('02:00');
```

It walks the whole products table and rewrites every document, so anything a lost or failed job left stale is repaired by morning. It takes about a minute for 1M rows, and it is hidden from `artisan list` because it is not meant to be a routine manual command.

There are only two reasons to run it yourself:

* **A fresh cluster.** The rebuild is the only thing that *creates* the index with its analyzer and mappings, so a brand new cluster needs one run before search works at all.
* **A mapping change.** The mapping is the schema of the search index: which fields exist and how each one is treated. Add `--fresh` to drop and recreate the index with the new mapping.

The nightly run does not use `--fresh`. Updating documents by id keeps search working throughout the rebuild, while dropping would leave the catalogue empty for a minute every night.

> **One known limit.** The rebuild only writes rows that exist, so it never removes *orphans*: a document whose row was deleted while its removal job was lost. Only `--fresh` clears those.

### When things go wrong

* **A search outage is not a write outage.** If OpenSearch is down, CRUD still succeeds. The job retries 5 times with backoff `[10, 30, 60, 120, 300]s`, then lands in `failed_jobs`. Replay it with `php artisan queue:retry`.
* **A slow attempt never runs twice.** Job `timeout` is 30s, below the queue's `retry_after` of 90s, so the queue never hands the job to a second worker while the first is still on it.
* **The one step that cannot be repeated is guarded.** `SyncSearchHitsJob` increments a counter, and a retry would count it twice, so the increment is claimed once per job uuid with an atomic `Cache::add`. Everything else is safe to repeat because it rewrites current state.
* **Search fails loudly.** An unreachable cluster returns `503`, a bad query returns `500`. It never quietly falls back to MySQL, which would bring back the exact load this design exists to avoid.

## 7. The API

### Public

| Method | Path | What it does |
|---|---|---|
| `GET` | `/api/products` | browse, alphabetical, OpenSearch only |
| `GET` | `/api/products?search=cofee` | ranked, typo tolerant search, OpenSearch only |
| `GET` | `/api/products/{id}` | one product from MySQL, and queues a popularity bump |

`?per_page=` is clamped to the limits in `config/pagination.php`. `relevance_score` appears on search hits only.

### Admin

First log in, then send the token back as `Authorization: Bearer <token>` on every admin request:

```bash
curl -X POST http://localhost:8000/api/admin/auth/login \
  -H "Accept: application/json" \
  -d "email=admin@example.com&password=password"
```

| Method | Path | What it does |
|---|---|---|
| `POST` | `/api/admin/auth/login` | Sanctum token (`admin@example.com` / `password`) |
| `GET` | `/api/admin/products` | the authoritative list, from MySQL |
| `POST` | `/api/admin/products` | create, fires `ProductCreated` |
| `PATCH` | `/api/admin/products/{id}` | update, fires `ProductUpdated` |
| `DELETE` | `/api/admin/products/{id}` | delete, fires `ProductDeleted` |

### A second performance problem, in the admin list

The admin list pages MySQL directly, and offset pagination needs a total to work out `last_page`. On 1M rows that `COUNT(*)` reads the whole index, because InnoDB cannot cache a table count. It measured **582ms of a 590ms request**, while fetching the 15 rows took 0.6ms.

The fix is not a faster count, it is **not counting on every request**:

```php
Product::query()->latest('id')->paginate(
    perPage: $this->perPage($request),
    total: $this->products->cachedCount(),   // give the paginator a total, it skips its own COUNT(*)
);
```

`ProductService::cachedCount()` caches the number, and `ProductObserver` drops that cache when a product is created or deleted. An update cannot change the row count, so it is left alone. The endpoint went to **about 2ms and one query**.

A TTL backs it up, because the seeder writes rows with `insertOrIgnore`, a query builder call that fires no model events for the observer to hear. That is also why `MillionProductSeeder` clears the cached count itself when it finishes.

Caching a count is safe here because a stale value only affects `last_page`, never the rows themselves.

## 8. Tests

78 tests, written with [Pest](https://pestphp.com).

```bash
php artisan test
```

They need a schema, created once:

```sql
CREATE DATABASE search_flow_test;
```

MySQL rather than SQLite, because `pdo_sqlite` is not enabled in this PHP build and testing on the same engine as production avoids surprises. Cache and queue use the array and sync drivers, so no Redis is needed.

Nothing talks to a real cluster. `Tests\Support\FakeOpenSearch` stands in for `OpenSearchService`, recording what was written and replaying a canned response.

| File | Covers |
|---|---|
| `Unit/SearchServiceTest.php` | the read path: field weights, fuzziness, sponsored sort, popularity boost, hydration, deep page clamping |
| `Feature/ProductIndexingTest.php` | the write path: events queue jobs, the job re-reads the row, delete removes the document, retries stay safe |
| `Feature/ProductApiTest.php` | the HTTP surface: search serves from the index with zero DB queries, detail reads MySQL, admin routes are gated |
| `Feature/ProductCountCacheTest.php` | the cached count: one query per warm up, dropped on create and delete, untouched by update |
| `Feature/AdminAuthTest.php` | login: token issued, wrong password and non admins refused, the token works |
| `Feature/SearchIndexCommandTest.php` | the rebuild: creates the index, bulk loads in chunks, `--fresh` only when asked |

The design claims are asserted, not just described: a search request issues **no database queries**, five failing attempts still count **one** view, and a page past the result window returns **empty instead of erroring**.

## 9. Running it

You need PHP 8.3+, Composer, MySQL, Redis and Docker. Docker runs OpenSearch. MySQL, Redis and PHP run on the host.

```bash
# 1. the search engine
docker compose up -d opensearch dashboards

# 2. the app
cp .env.example .env          # set DB_*, REDIS_*, OPENSEARCH_HOSTS
composer install
php artisan key:generate
php artisan migrate
php artisan storage:link      # so uploaded product images are reachable

# 3. data (admin user, sample products, then ~1M products)
php artisan db:seed

# 4. build the index and its mappings
php artisan search:index --fresh

# 5. two terminals
php artisan queue:work
php artisan serve

# 6. try a typo
curl "http://localhost:8000/api/products?search=ipone"
```

**The queue worker is not optional.** Without it, writes succeed and search silently goes stale.

The nightly rebuild needs something to drive the scheduler. Run `php artisan schedule:work` in a third terminal locally, or in production give cron one entry:

```
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

* OpenSearch: <http://localhost:9200> and Dashboards: <http://localhost:5601>
* `.env.example` sets `REDIS_CLIENT=predis`, where Laravel's own default is `phpredis`. Predis is a pure PHP client that arrives with `composer install`, while phpredis is a C extension you have to enable in `php.ini` first. Predis means a fresh clone runs without compiling anything. If your PHP does have the extension, `REDIS_CLIENT=phpredis` is faster and needs no code change.
* The compose cluster sets `DISABLE_SECURITY_PLUGIN=true`, so local traffic is plain HTTP. **Dev only.** A real deployment needs TLS and auth, which is what `OPENSEARCH_USERNAME` and `OPENSEARCH_SSL_VERIFY` are for.
* `docker-compose.yml` also defines `mysql`, `redis` and an `app` service for a machine with nothing installed. `app` sits behind a profile: `docker compose --profile full up`. MySQL publishes 3307 so it does not clash with a local 3306.

### Settings

All in [`config/opensearch.php`](config/opensearch.php), all overridable from `.env`.

| Env var | Default | What it does |
|---|---|---|
| `OPENSEARCH_HOSTS` | `http://localhost:9200` | cluster endpoint (a load balancer in production) |
| `OPENSEARCH_REQUEST_TIMEOUT` | `2.0` | per request timeout, fail fast |
| `OPENSEARCH_RETRIES` | `2` | transport retries for network blips |
| `OPENSEARCH_BULK_SIZE` | `10000` | documents per bulk request during a rebuild |
| `OPENSEARCH_PRODUCTS_SHARDS` | `1` | how many pieces the index is split into, plenty for 1M documents on one node |
| `OPENSEARCH_PRODUCTS_REPLICAS` | `0` | copies kept for redundancy: `0` on a dev box, `1` or more in production |

Page sizes live in [`config/pagination.php`](config/pagination.php).

## 10. The rules, in one place

1. MySQL is the source of truth. OpenSearch is a copy built for reading.
2. Writes announce what happened. The queue does the indexing.
3. Search reads OpenSearch only, never MySQL.
4. Jobs carry an id and re-read the row, never a payload.
5. Only the nightly rebuild scans the database. Everything else is incremental.
6. A search outage is not a write outage.

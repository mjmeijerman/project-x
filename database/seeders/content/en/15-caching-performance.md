---
title: Caching en performance
order: 15
slug: caching-performance
minutes: 50
---

# Caching en performance

## What you learn here

- `Cache::remember`, `put`, `forget`, TTLs, and why `rememberForever` is almost always wrong.
- Cache tags: which drivers support them and which don't (database and file do not).
- Detecting N+1 with `DB::listen`, `preventLazyLoading`, and the pitfall with a standalone `find()`.
- `withCount` instead of `count()` in a loop, and proving indexes with `EXPLAIN QUERY PLAN`.
- What Octane changes: no state in properties, and `scoped()` instead of `singleton()`.

## Explanation

Performance issues in Laravel are rarely about slow code; they are usually caused by too many queries per page, a missing index, or repeatedly recomputing the same result. Caching solves the third problem, eager loading the first, and a proper index the second — and you should fix them in that order, because caching a slow query is a band-aid on a broken leg. The three core cache methods you need are `remember` (check-then-store on a miss), `put` (write without checking), and `forget` (invalidate a key), while `rememberForever` is almost always a mistake because stale data will silently survive schema changes. A TTL is an upper bound, not a guarantee, so you should invalidate cache keys in model observers or events the moment data changes rather than waiting for expiration. Cache your query result, not your view, because a per-user view that gets cached will leak one user's data to another. Cache tags let you flush a whole group of keys at once, but only drivers like Redis, Memcached, Array, DynamoDB, and APC support them — the database and file stores throw a `BadMethodCallException`. N+1 queries are detected by counting queries with `DB::listen` inside a test, and the fix is always `with()` for eager loading. `preventLazyLoading` throws a `LazyLoadingViolationException` in non-production environments, but it only triggers when hydrating a collection, not on a standalone `find()`, and freshly created models skip the check entirely. `withCount` replaces the anti-pattern of calling `count()` in a loop with a single extra subquery in the same SQL statement, and it supports filtered counts via a closure. The only honest proof that an index works is `EXPLAIN QUERY PLAN` (SQLite) or `EXPLAIN` (MySQL): you want to see `SEARCH ... USING INDEX` instead of `SCAN` plus a `TEMP B-TREE` sort. Octane keeps your application in memory between requests, which means no state in singleton properties, `scoped()` instead of `singleton()` for per-request bindings, and static properties that must be reset in a `RequestReceived` listener. Octane does not make an N+1 faster; it only doubles your throughput and doubles your surprises, so enable it only after queries and indexes are in order.

## When you are done

- [ ] `php artisan tinker --execute="echo Cache::remember('x', 60, fn () => 'berekend');"` prints `berekend`.
- [ ] `./vendor/bin/pest tests/Feature/NPlusOneTest.php` is green, including the lazy-load test.
- [ ] `php artisan tinker --execute="echo app('cache')->store('array')->tags(['a'])->put('k', 1, 60);"` produces no error.
- [ ] `sqlite3 database/database.sqlite "EXPLAIN QUERY PLAN SELECT * FROM courses WHERE published = 1 ORDER BY created_at DESC;"` shows `USING INDEX`.
- [ ] `sqlite3 database/database.sqlite ".indexes courses"` lists the index.
- [ ] `./vendor/bin/pest` stays green.
- [ ] `php artisan config:cache && php artisan config:clear` completes without errors.

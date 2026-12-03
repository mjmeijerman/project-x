---
title: Queues, batches en Horizon
order: 14
slug: queues-horizon
minutes: 55
---

# Queues, batches en Horizon

## What you learn here

- `ShouldQueue`, `dispatch()`, and what lands in the `jobs` table.
- Retries, backoff, `$timeout`, `failed()` — and why `tries` means "attempts including the first."
- Chains (sequential, stop on error) and batches (parallel, with `then`/`catch`).
- Events with queued listeners; the decoupling between "something happened" and "this still needs to happen."
- The scheduler in `routes/console.php`, `onOneServer()`, and Horizon's role in the stack.

## Explanation

A Laravel queue is a table or Redis list of serialized PHP objects: `dispatch()` writes a job, a worker picks it up, and the job class's `handle()` method does the work. The critical constraint is that your job must be serializable — no closures, no open Eloquent connections — and it runs outside the request lifecycle, so there is no session and no `auth()->user()`. Retries are governed by `$tries` (which counts the initial attempt plus retries) and `$backoff`, where an array form like `[10, 60, 300]` lets you escalate delays for flaky external services. `$timeout` is a hard wall-clock limit that kills the PHP process, and `retry_after` in `config/queue.php` must exceed it to prevent a second worker from grabbing the same job mid-execution. The `failed()` method is your cleanup and alerting hook, and the `failed_jobs` table is your operational triage queue managed via `queue:failed`, `queue:retry`, and `queue:flush`. Chains execute jobs sequentially and halt on the first exception, making them ideal for step-by-step workflows where each step depends on the previous one's output. Batches, by contrast, allow parallel execution with a `then`/`catch` finalization callback, require the `Batchable` trait, and track progress in the `job_batches` table. Queued listeners decouple "something happened" from "this still needs to be done," but a listener dispatched inside a transaction may see uncommitted data unless you wrap the dispatch in `DB::afterCommit`. The scheduler lives in `routes/console.php` in Laravel 11+, and `onOneServer()` requires a shared cache store so that only one instance fires the job across a multi-server deployment. Horizon is a Redis-specific dashboard and worker supervisor — not a queue driver — that gives you throughput, wait times, and retry controls, but it is only useful once you have actually moved to Redis.

## When you are done

- [ ] `php artisan queue:work --stop-when-empty` prints `DONE` per job and ends with `Worker STOPPED`.
- [ ] `php artisan queue:failed` shows the failed `FlakyCertificate`.
- [ ] `php artisan queue:retry all` restores it and `queue:failed` is empty afterwards.
- [ ] `php artisan queue:monitor default --max=100` prints the queue statistics.
- [ ] `php artisan schedule:list` shows two entries.
- [ ] `sqlite3 database/database.sqlite "select name,total_jobs,pending_jobs from job_batches;"` shows your batch.
- [ ] `./vendor/bin/pest` stays green with `Queue::fake()`.

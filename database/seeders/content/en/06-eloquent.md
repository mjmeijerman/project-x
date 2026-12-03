---
title: Eloquent
order: 6
slug: eloquent
minutes: 60
---

# Eloquent

## What you learn here

- Create a model and understand its conventions ($fillable, $casts, table naming, primary key).
- Define and use the four core relations: hasMany, belongsTo, belongsToMany, hasManyThrough.
- Identify, solve, and prevent N+1 queries using with(), withCount(), and Model::preventLazyLoading().
- Apply casts, accessors, and mutators via the Attribute class.
- Write local scopes and understand when to prefer a query object instead.
- Recognize where Active Record conflicts with hexagonal architecture and apply the three practical solutions.

## Explanation

Eloquent is Laravel's Active Record implementation where a single class serves as your table, query builder, and domain object simultaneously. A model derives its table name from the class name (Course → courses) and expects id, created_at, and updated_at columns by default. The $fillable property acts as a mass-assignment whitelist, and $guarded = [] is discouraged in new projects. The four core relations you need are hasMany, belongsTo, belongsToMany (with pivot data), and hasManyThrough. Relations are lazy by default, which in a loop over 50 courses produces 51 queries — the classic N+1 problem. You solve N+1 with with() for eager loading and withCount() for counts without loading rows, and you prevent it globally with Model::preventLazyLoading() in the AppServiceProvider. Casts convert values on read and write (boolean, immutable_datetime), while the Attribute class replaces the older getter/setter methods for derived values. Local scopes are named query fragments for simple filters, but once a scope starts carrying business logic with parameters, a query object or action class is more appropriate. Practical query tools include whereHas() for filtering on a relation's attributes, load() for deferred eager loading, and chunkById() or lazy() for processing large tables in memory-safe batches. Writing goes through the model with immediate persistence — there is no unit of work — so you wrap multiple writes in DB::transaction() and use observers for side effects rather than business rules. In a hexagonal architecture, Active Record conflicts with keeping the domain free of framework knowledge, and the three real-world solutions are accepting fat models, adding action and query-object classes, or full separation with mappers. The key is to choose deliberately, document the decision in an ADR, and stay consistent rather than leaving business rules scattered across controllers, scopes, and observers.

## When you are done

- [ ] `php artisan tinker --execute="echo App\Models\Course::query()->published()->count();"` prints 1 or more.
- [ ] `php artisan tinker --execute="echo App\Models\Course::first()->modules->count();"` prints 3.
- [ ] `php artisan tinker --execute="echo App\Models\Participant::first()->courses()->count();"` prints 1 or more.
- [ ] `grep -n 'preventLazyLoading' app/Providers/AppServiceProvider.php` prints a matching line.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/rapport` prints 200 (no lazy-loading exception).
- [ ] The query log for /rapport shows at most 3 queries, not 1 + 2 × the number of courses.
- [ ] `php artisan test` stays green after enabling preventLazyLoading.

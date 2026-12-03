---
title: Capstone: het eindproject
order: 19
slug: capstone-eindproject
minutes: 120
---

# Capstone: het eindproject

## Wat je hier leert

- Distinguish three bounded contexts (Catalog, Enrollment, Certification) and understand why they must not share a single model.
- Apply hexagonal architecture per context with Domain, Application, and Infrastructure layers and the correct dependency direction.
- Use ports and adapters so a domain service depends on an interface (e.g., CertificateNumberGenerator) rather than a database.
- Enforce an invariant in an aggregate that cannot be bypassed, and write a test that proves it.
- Write Pest tests in four parts (arrange, act, assert) plus an arch-test that guards the domain boundary.

## Uitleg

het eindproject is a capstone project where you build a mini-platform for organizations to offer training courses, enroll participants, and issue expiring certificates. The goal is not to "finish it" but to get the boundaries right: three bounded contexts (Catalog, Enrollment, Certification) that share no tables or classes, only identifiers. Each context follows a hexagonal structure with Domain, Application, and Infrastructure layers, where the Domain knows nothing of Laravel and the Infrastructure is the only layer aware of a database. The temptation to build one giant Course model with enrollments, exams, and certificates attached will break the moment a cross-cutting rule like "archiving a course cancels running exams" appears. Ports and adapters let the domain declare an interface like CertificateNumberGenerator while the infrastructure implements it with a database sequence or Redis, keeping domain tests deterministic without a database. Invariants are enforced in the constructors of readonly value objects such as Score and Validity, so an invalid state simply cannot exist in your system. Validity takes time as a parameter (isExpiredOn) rather than reading a global clock, making it testable without Carbon::setTestNow. Pest tests follow a four-part structure—arrange, act, assert—and use datasets for boundary cases where bugs actually live. An arch-test of three lines fails immediately if anyone introduces an Illuminate import into a domain class, and it belongs in your first commit, not the last. The recommended build order is Catalog first (simplest), then Enrollment (forces you to choose a repository interface or projection), and finally Certification (hardest invariant), because building Certification first means discovering your boundaries too late. The project deliberately excludes authentication, admin UI, and queues so you stay focused on boundaries and invariants, and any sub-task that exceeds twenty minutes signals your design is too large. The domains you build here carry over into the demo project that follows this course, so this is not a throwaway exercise.

## Klaar als

- [ ] `ls app/Domain` shows `Catalog Enrollment Certification Shared`.
- [ ] `./vendor/bin/pest tests/Unit/CertificationTest.php` is green.
- [ ] `./vendor/bin/pest --filter=arch` is green, including the domain boundary test.
- [ ] `./vendor/bin/phpstan analyse --no-progress --memory-limit=1G` prints `0 errors`.
- [ ] `./vendor/bin/pint --test` prints `passed`.
- [ ] `./vendor/bin/pest --compact` is green.
- [ ] `grep -rn "Illuminate" app/Domain | wc -l` prints `0`.
- [ ] Each context has one line in the README stating its invariant.

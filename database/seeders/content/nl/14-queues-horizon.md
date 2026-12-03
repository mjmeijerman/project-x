---
title: Queues, batches en Horizon
order: 14
slug: queues-horizon
minutes: 55
---

# Queues, batches en Horizon

## Wat je hier leert

- `ShouldQueue`, `dispatch()`, en wat er in de `jobs`-tabel belandt.
- Retries, backoff, `$timeout`, `failed()` — en waarom `tries` niet "pogingen" maar "pogingen inclusief de eerste" is.
- Chains (volgorde, stoppen bij fout) en batches (parallel, met `then`/`catch`).
- Events met queued listeners; de ontkoppeling tussen "er gebeurde iets" en "dit moet nog gebeuren".
- De scheduler in `routes/console.php`, `onOneServer()`, en Horizon's plaats in het geheel.

## Uitleg

Een queue is in Laravel een tabel of een Redis-lijst met seriële PHP-objecten. `dispatch()` schrijft een
job weg, een worker pakt hem op, en de job-class doet het werk. Dat is het hele model. Het mooie is dat
je job-class gewone code is die je los kunt testen; het gevaarlijke is dat je job-class buiten je request
draait, zonder sessie, zonder `auth()->user()`, en soms drie keer.

Deze module gaat over de vier dingen die je moet beheersen: retries met backoff, chains en batches,
events met queued listeners, en de scheduler. Horizon komt op zijn plek: het is een dashboard en een
worker-manager voor Redis, en pas nuttig als je écht Redis draait.

**De basis.** Een job is een class met `handle()`:

```php
final class GenerateCertificate implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $enrollmentId) {}

    public function handle(): void
    {
        // het werk
    }
}
```

`GenerateCertificate::dispatch(42)` schrijft een rij in `jobs` met de class-naam en de geserialiseerde
constructor-argumenten. De worker haalt hem op, maakt de class opnieuw aan met die argumenten, en roept
`handle()` aan. Twee gevolgen die je moet kennen: je job moet serialiseerbaar zijn (geen closures, geen
Eloquent-model met een open verbinding — gebruik een id), en je `handle()` krijgt zijn dependencies via
de container, dus type-hint gewoon je services.

`ShouldQueue` op de **event** of **listener** is de andere helft: een event dat queued is, wordt pas
afgehandeld als een worker draait. Dat is precies wat je wilt bij "stuur een mail" en precies wat je
niet wilt bij "log deze regel".

**Retries.** `$tries = 3` betekent: de eerste poging plus twee herkansingen. Bij een fout wordt de job
teruggezet met een delay. Die delay regel je met `$backoff`:

```php
public int $backoff = 30;                  // elke herkansing 30 seconden later
public array $backoff = [10, 60, 300];     // eerste herkansing na 10s, dan 60s, dan 300s
```

De array-vorm is de juiste voor externe diensten: een API die even weg is, is na tien seconden terug;
een API die overbelast is, heeft een minuut nodig. Met een vaste backoff van 30 seconden klop je vijf
keer snel aan en geef je op.

`$timeout = 30` is iets anders dan `tries`: het is de muur waarop de worker het PHP-proces stopt. Een job
die een PDF rendert en 45 seconden nodig heeft, faalt met een timeout en ziet eruit als een fout die je
niet in je code kunt vinden. Zet `timeout` hoger dan je langste legitieme looptijd, en `retry_after` in
`config/queue.php` hoger dan je `timeout` — anders pakt een tweede worker dezelfde job op terwijl de
eerste nog bezig is.

`failed(Throwable $e)` is de plek voor opruimen en alarmeren. De job belandt in `failed_jobs`, en die
tabel is je wachtrij voor de helpdesk: `php artisan queue:failed` laat zien wat er stuk is,
`php artisan queue:retry all` zet alles terug, `php artisan queue:flush` gooit het weg. Doe dat laatste
nooit zonder te kijken wat erin zit.

**Chains.** Een chain is een reeks jobs die in volgorde draait, en stopt bij de eerste fout:

```php
Bus::chain([
    new RenderCertificatePdf($enrollmentId),
    new StoreCertificate($enrollmentId),
    new SendCertificateMail($enrollmentId),
])->dispatch();
```

Dit is het patroon voor "stap 2 heeft de output van stap 1 nodig". Geeft stap 1 een exception, dan
draaien 2 en 3 niet. Let op: een chain met drie jobs is drie rijen in de `jobs`-tabel, niet één; de
chain-state zit in de payload van de laatste job. Een `chain` met 500 jobs is een slecht idee — dat is
geen keten meer maar een batch.

**Batches.** Een batch is een set jobs die parallel mogen, met een eindafhandeling:

```php
$batch = Bus::batch([
    new RenderCertificatePdf(1),
    new RenderCertificatePdf(2),
])->name('certificaten')
  ->then(fn (Batch $batch) => Log::info('alles klaar'))
  ->catch(fn (Batch $batch, Throwable $e) => Log::error('mislukt', ['e' => $e->getMessage()]))
  ->dispatch();
```

Een job in een batch moet de `Batchable`-trait hebben, anders krijg je
`Attempted to batch job …, but it does not use the Batchable trait`. De staat staat in `job_batches`:
`total_jobs`, `pending_jobs`, `failed_jobs`, `finished_at`. `$batch->progress()` geeft een percentage, en
dat is wat je in een UI toont ("3 van de 12 certificaten klaar"). `Bus::batch(...)->allowFailures()` als
één fout niet de hele batch mag stoppen.

**Events en queued listeners.** Dit is de ontkoppeling die je in Symfony met de event-dispatcher doet:

```php
// de actie
event(new CertificateIssued($enrollmentId));

// de listener, queued
final class QueueCertificateMail implements ShouldQueue
{
    public function handle(CertificateIssued $event): void
    {
        SendNotification::dispatch('mail', $event->enrollmentId);
    }
}
```

Registreren doe je in `AppServiceProvider::boot()` met `Event::listen()`, of met discoverie als je de
listener in `app/Listeners` zet en `EventServiceProvider` gebruikt. Eén waarschuwing: een queued
listener ziet geen wijzigingen die na het event nog in dezelfde transactie gebeuren. Dispatch je een
event binnen een transactie, gebruik dan `DB::afterCommit(fn () => event(...))`, anders pakt de worker
een rij die nog niet gecommit is (of erger: die teruggerold wordt).

**De scheduler.** In Laravel 11 en later staat je schema in `routes/console.php`:

```php
Schedule::job(new SendNotification('digest', 0))->dailyAt('06:00')->onOneServer();
Schedule::command('queue:prune-failed --hours=168')->weekly();
```

`php artisan schedule:list` laat zien wat er wanneer draait — dat is je eerste check als "de cron doet
het niet". `onOneServer()` vraagt een gedeelde cache-store (Redis of database, geen `array`), want de
lock moet door alle servers gedeeld worden. En de cron-regel op je server is één regel:
`* * * * * cd /pad && php artisan schedule:run >> /dev/null 2>&1`. Vergeet je die, dan draait er niets, en
`schedule:list` ziet er ondertussen perfect uit.

**Horizon.** Horizon is een dashboard plus een supervisor voor Redis-queues. Het is géén queue-driver:
het beheert je workers, toont doorvoer, wachttijden, mislukte jobs, en laat je een job opnieuw proberen.
Installeren: `composer require laravel/horizon`, `php artisan horizon:install`, en dan `php artisan horizon`
in plaats van `queue:work`. Het vereist Redis (of een Redis-compatible store) en de `pcntl`-extensie; op
deze machine staan beide niet, dus Horizon is hier niet gedraaid — dat staat in het rapport en niet in de
klaar-als-lijst. De database-driver heeft geen dashboard; `queue:monitor` geeft je de wachttijd en dat is
genoeg tot je Redis hebt.

## Klaar als

- [ ] `php artisan queue:work --stop-when-empty` print per job `DONE` en eindigt met `Worker STOPPED`.
- [ ] `php artisan queue:failed` toont de gefaalde `FlakyCertificate`.
- [ ] `php artisan queue:retry all` zet hem terug en `queue:failed` is daarna leeg.
- [ ] `php artisan queue:monitor default --max=100` print de wachtrij-statistieken.
- [ ] `php artisan schedule:list` toont twee regels.
- [ ] `sqlite3 database/database.sqlite "select name,total_jobs,pending_jobs from job_batches;"` toont je batch.
- [ ] `./vendor/bin/pest` blijft groen met `Queue::fake()`.

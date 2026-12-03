---
title: Capstone: het eindproject
order: 19
slug: capstone-eindproject
minutes: 120
---

# Capstone: het eindproject

## Wat je hier leert

- Drie bounded contexts onderscheiden: Catalog, Enrollment, Certification — en waarom ze niet één model delen.
- Hexagonal per context: `Domain`, `Application`, `Infrastructure`, en de richting van de afhankelijkheden.
- Poorten en adapters: een domein-service die een `CertificateNumberGenerator` vraagt, niet een `DB`.
- Een invariant in een aggregate die je niet kunt omzeilen, en een test die hem bewijst.
- Pest-tests in vier delen: arrange, act, assert, en een arch-test die de grens bewaakt.

## Uitleg

het eindproject is de generale repetitie: een mini-platform waar organisaties trainingen aanbieden,
deelnemers zich inschrijven, en er certificaten worden uitgegeven die verlopen. Klein genoeg om in twee
uur te bouwen, groot genoeg om de fouten te maken die je in een echt project ook maakt.

De opdracht is niet "maak het af". De opdracht is **de grenzen kloppend krijgen**. Drie contexts,
hexagonal per context, en tests die het gedrag beschrijven. Wie hier de domeinlogica in een controller
stopt, krijgt hetzelfde als in Symfony met logica in een controller: het werkt, en de volgende
feature breekt het.

De domeinen komen terug in het demo-project dat na deze cursus volgt. Dit is dus geen oefening die je
weggooit.

**De drie contexts.** Ze delen geen tabellen en geen classes. Wat ze delen is een identifier.

| Context | Kernwoorden | Vraagt aan anderen | Bezit |
|---|---|---|---|
| Catalog | cursus, versie, publicatie | niets | `courses`, `course_versions` |
| Enrollment | deelnemer, inschrijving, voortgang | een gepubliceerde cursusversie | `enrollments` |
| Certification | examen, score, certificaat, geldigheid | een afgeronde inschrijving | `exams`, `certificates` |

De verleiding is één `Course`-model met `enrollments`, `exams` en `certificates` eraan. Dat werkt tot het
moment dat "een cursus archiveren" ook "lopende examens annuleren" blijkt te betekenen, en dan zit die
regel in een model dat vier teams aanpassen. De grens is niet cosmetisch: elke context heeft zijn eigen
betekenis van hetzelfde woord. In Catalog is een cursus een product met versies. In Enrollment is het een
versie waar iemand aan begonnen is. In Certification is het alleen een label op een certificaat.

**Hexagonal, concreet.** Per context drie mappen:

```
app/Domain/Certification/          Score, Validity, CertificateIssuer, IssuedCertificate
app/Application/Certification/     IssueCertificate (command handler)
app/Infrastructure/Certification/  EloquentCertificateRepository, DatabaseNumberGenerator
```

De regel: `Domain` kent niets van Laravel. Geen `Model`, geen `Cache`, geen `DB`. `Application` kent
Laravel wel (transacties, queues) maar geen HTTP. `Infrastructure` kent alles, en is de enige plek die
weet dat er een database is.

Bewijs het met een arch-test:

```php
arch('het domein kent geen framework')
    ->expect('App\Domain')
    ->not->toUse(['Illuminate', 'Laravel']);
```

Die test kost drie regels en hij faalt meteen als iemand `use Illuminate\Support\Facades\DB;` in een
domeinclass zet. Zet hem in je eerste commit, niet in de laatste.

**Poorten.** Een certificaat krijgt een nummer. Het domein beslist het *formaat* (`CRD-2026-0001`), de
infrastructuur levert de *reeks*. Dus:

```php
interface CertificateNumberGenerator
{
    public function next(): string;
}
```

Het domein declareert de interface (`App\Domain\Certification\CertificateNumberGenerator`), de
infrastructuur implementeert hem met een database-sequence of Redis, en `AppServiceProvider` bindt hem.
In een test geef je een teller die `CRD-TEST-0001` teruggeeft, en dan is je domeintest deterministisch
zonder database. Dat is dezelfde truc als een Symfony-service met een interface, en het is de reden dat
hexagonal in PHP werkt: de container doet het werk.

**Een invariant die je niet kunt omzeilen.** `Score` valideert in de constructor:

```php
final readonly class Score
{
    public function __construct(public int $points)
    {
        if ($points < 0 || $points > 100) {
            throw new InvalidArgumentException('Een score ligt tussen 0 en 100.');
        }
    }

    public function isPassing(): bool
    {
        return $this->points >= 70;
    }
}
```

`readonly` en een exception in de constructor betekent: er bestaat geen ongeldige `Score` in je systeem.
Geen `validate()`-method die iemand kan vergeten, geen "hij is nog niet gevalideerd"-state. In Doctrine
zou je hier een Value Object met een custom type voor schrijven; in Laravel met Eloquent cast je naar een
value object (`'score' => Score::class`) of je bewaart de int en maakt het object bij het lezen.

**Geldigheid is tijd.** `Validity` bezit de regel, niet de database:

```php
final readonly class Validity
{
    public function expiresOn(): DateTimeImmutable
    {
        return $this->issuedOn->modify(sprintf('+%d months', $this->months));
    }

    public function isExpiredOn(DateTimeImmutable $moment): bool
    {
        return $moment > $this->expiresOn();
    }
}
```

`isExpiredOn($moment)` in plaats van `isExpired()` is de belangrijkste keuze: de tijd is een parameter,
dus je test hem zonder `Carbon::setTestNow` en zonder te wachten. Een `expires_at`-kolom is een
opslagdetail; de regel hoort in het object.

**De vierdelige Pest-test.** Elke test leest als een zin:

```php
it('keurt een score onder de grens af', function (): void {
    // Arrange
    $issuer = new CertificateIssuer;

    // Act
    $certificate = $issuer->issue('Ada', new Score(69), new DateTimeImmutable('2026-01-01'));

    // Assert
    expect($certificate)->toBeNull();
});
```

En de grensgevallen als dataset, want daar wonen de bugs:

```php
it('keurt scores rond de grens correct', function (int $points, bool $passing): void {
    $certificate = (new CertificateIssuer)->issue('Ada', new Score($points), new DateTimeImmutable('2026-01-01'));

    expect($certificate !== null)->toBe($passing);
})->with([
    'net gezakt' => [69, false],
    'net gehaald' => [70, true],
    'perfect' => [100, true],
    'nul' => [0, false],
]);
```

**Wat je niet bouwt.** Geen authenticatie-UI (module 09 doet dat), geen admin (module 16), geen queue
(module 14). De capstone gaat over grenzen en invarianten. Duurt een onderdeel langer dan twintig
minuten, dan is je ontwerp te groot — knip het af en schrijf op wat je hebt geleerd.

**De volgorde die werkt.** Catalog eerst (het is het simpelste: een cursus met versies en een
publicatievlag). Dan Enrollment, want die leest uit Catalog en dat dwingt je de grens te kiezen: een
repository-interface, of een query op een projection. Dan Certification, want die leest uit Enrollment en
heeft de lastigste invariant (geldigheid). Bouw je Certification eerst, dan ontdek je de grenzen pas als
het te laat is.

## Klaar als

- [ ] `ls app/Domain` toont `Catalog Enrollment Certification Shared`.
- [ ] `./vendor/bin/pest tests/Unit/CertificationTest.php` is groen.
- [ ] `./vendor/bin/pest --filter=arch` is groen, inclusief de domeingrens.
- [ ] `./vendor/bin/phpstan analyse --no-progress --memory-limit=1G` print `0 errors`.
- [ ] `./vendor/bin/pint --test` print `passed`.
- [ ] `./vendor/bin/pest --compact` is groen.
- [ ] `grep -rn "Illuminate" app/Domain | wc -l` print `0`.
- [ ] Elke context heeft één regel in de README met zijn invariant.

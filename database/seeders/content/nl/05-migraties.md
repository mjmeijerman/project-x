---
title: Migraties, seeders en factories
order: 5
slug: migraties
minutes: 45
---

# Migraties, seeders en factories

## Wat je hier leert

- Een migratie maken, schrijven en terugdraaien.
- Kolomtypes, defaults, indexen en foreign keys met de schema-builder.
- Het verschil tussen `migrate`, `migrate:fresh`, `migrate:refresh` en `migrate:rollback`.
- Seeders voor referentiedata en factories voor testdata.
- Waarom Laravel's migratie geen `down()` mag vergeten en Doctrine's `down()` zeldzamer is.

## Uitleg

Met Doctrine migreer je een *schema* dat je eerder in mapping hebt beschreven. Bij Laravel migreer je
in PHP met de schema-builder en is er geen mapping: je model leest de tabel die je migratie heeft
gemaakt. Dat betekent ook iets belangrijks: in Laravel is de migratie je enige waarheid over je
schema. Er is geen `doctrine:schema:validate` die je vertelt dat je entity en je tabel uit elkaar
lopen, want er is geen entity-mapping om uit elkaar te lopen.

Deze module gebruikt het domein van een trainingsplatform: `courses`, `course_modules`, `participants`,
`enrollments`. Je bouwt die vier tabellen met indexen en foreign keys, vult ze met een seeder en een
factory, en leert de commando's waarmee je een database in één seconde terugzet.

Een migratie is een class met `up()` en `down()`. De bestandsnaam begint met een tijdstempel, en
Laravel voert ze in die volgorde uit:

```bash
php artisan make:migration create_courses_table
php artisan make:migration add_published_at_to_courses_table --table=courses
php artisan make:model Course -mf      # model + migratie + factory in één keer
```

```php
<?php
// database/migrations/2026_01_05_000001_create_courses_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->boolean('is_published')->default(false);
            $table->unsignedSmallInteger('estimated_minutes')->default(0);
            $table->timestamps();

            $table->index(['is_published', 'title']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
```

Kolomtypes die je moet kennen, met het onderliggende SQL-type tussen haakjes: `id()` (bigint unsigned
auto-increment), `foreignId()` (bigint unsigned), `string($len = 255)` (varchar), `text()`, `json()`,
`boolean()` (tinyint(1)), `integer()`, `bigInteger()`, `decimal('prijs', 8, 2)`, `date()`,
`dateTime()`, `timestamp()`, `enum('status', ['draft', 'published'])`, `uuid()`, `timestamps()`
(`created_at`, `updated_at`, nullable), `softDeletes()` (`deleted_at`).

Foreign keys gaan met `foreignId()->constrained()`:

```php
Schema::create('enrollments', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
    $table->foreignId('course_id')->constrained()->cascadeOnDelete();
    $table->enum('status', ['active', 'completed', 'withdrawn'])->default('active');
    $table->unsignedTinyInteger('progress_percent')->default(0);
    $table->timestamp('completed_at')->nullable();
    $table->timestamps();

    $table->unique(['participant_id', 'course_id']);
    $table->index(['course_id', 'status']);
});
```

`->constrained()` leidt de tabelnaam af (`participant_id` → `participants`) en de kolom (`id`). Wijkt
je conventie af, dan geef je het expliciet: `->constrained(table: 'deelnemers', column: 'uuid')`.

**Migratie-commando's.** Dit is het rijtje dat je dagelijks gebruikt:

```bash
php artisan migrate                    # alles wat nog niet gedraaid is
php artisan migrate:status             # wat is gedraaid, wat niet
php artisan migrate:rollback           # laatste batch terug
php artisan migrate:rollback --step=1  # alleen de laatste migratie
php artisan migrate:refresh            # alles terug en opnieuw
php artisan migrate:fresh              # alle tabellen droppen en opnieuw (geen down() nodig)
php artisan migrate:fresh --seed       # idem, plus seeders
```

`migrate:fresh` is sneller dan `refresh` omdat het geen `down()` aanroept, en daarom gevaarlijk: het
dropt je hele database. Nooit tegen productie. `migrate:refresh` gebruikt je `down()` en is dus de
manier om te controleren of je rollback echt werkt.

Wijzig je een bestaande tabel, dan maak je een nieuwe migratie met `--table=courses` en gebruik je
`Schema::table()` in plaats van `Schema::create()`. Kolommen aanpassen gaat met `->change()`:
`$table->string('title', 160)->change();`. Let op de volgorde: eerst de kolom toevoegen, dan vullen, en in
een tweede release de oude kolom droppen. Een migratie die in één stap kolom, data en index verandert, kun
je niet terugdraaien zonder dataverlies.

Twee gewoonten uit Doctrine die hier nog belangrijker zijn. Indexnamen moeten uniek zijn binnen de
database en MySQL staat 64 tekens toe: `['participant_id', 'course_id', 'status']` levert een naam op die
je beter zelf zet (`->unique(..., 'enrollments_participant_course_unique')`). En data-migraties horen in
een eigen migratie, niet in de `up()` die je schema maakt: dan kun je ze onafhankelijk terugdraaien en
testen. Draai je een migratie tegen een gevulde database, kijk dan eerst met
`php artisan migrate --pretend` welke SQL er komt — dat is Laravel's `--dry-run`.

**Seeders** vullen referentiedata: rollen, categorieën, een demo-cursus. **Factories** maken random
data voor tests en demo's. Dat onderscheid is dezelfde grens als tussen Doctrine fixtures en
`doctrine:fixtures:load`, met één verschil: factories zijn classes met een definitie, geen YAML.

```bash
php artisan make:seeder CourseSeeder
php artisan make:factory ParticipantFactory --model=Participant
php artisan db:seed --class=CourseSeeder
```

```php
<?php
// database/factories/ParticipantFactory.php

namespace Database\Factories;

use App\Models\Participant;
use Illuminate\Database\Eloquent\Factories\Factory;

class ParticipantFactory extends Factory
{
    protected $model = Participant::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'locale' => 'nl_NL',
        ];
    }
}
```

`fake()` is Faker, maar zonder de `Doctrine\Common\DataFixtures`-laag eromheen. In een seeder roep je
hem aan: `Participant::factory()->count(50)->create()`.

Foreign keys zet je met `->constrained()`:
`$table->foreignId('course_id')->constrained()->cascadeOnDelete();` maakt de kolom, de index en de
constraint in één regel. Denk bewust na over `cascadeOnDelete()` — bij een inschrijving wil je hem, bij een
factuur zeker niet (`->restrictOnDelete()`). En omdat je database de waarheid is, test je migraties tegen
een echte database: `DB_DATABASE=mentor_test php artisan migrate:fresh` in je pipeline, niet tegen SQLite
in-memory als productie MariaDB is. Het verschil in kolomtypes en indexgedrag tussen SQLite en MariaDB is
precies het soort verschil dat pas in productie opvalt.

**En Doctrine dan?** Doctrine's `down()` is in de praktijk vaak leeg, omdat je met `migrate:fresh`
alles weggooit en met `doctrine:migrations:diff` je schema uit je mapping genereert. Laravel heeft dat
laatste niet: er is geen diff, want er is geen mapping. Je schrijft je wijziging met de hand. Dat is
meer werk en minder foutgevoelig dan het lijkt — je ziet tenminste wat er gebeurt.

## Klaar als

- [ ] `php artisan migrate:fresh --seed` eindigt zonder fout en print de seeding-stap.
- [ ] `php artisan migrate:status` toont vijf migraties (`users`, `cache`, `jobs`, en je vier eigen tabellen samen met de standaardmigraties) als `Ran`.
- [ ] `php artisan migrate:rollback --step=1` draait je laatste migratie terug zonder fout, gevolgd door `php artisan migrate`.
- [ ] `php artisan tinker --execute="echo App\Models\Enrollment::count();"` print `50` of meer.
- [ ] `mysql -u mentor -p mentor -e "SHOW INDEX FROM enrollments;"` toont de unieke index op `participant_id, course_id`.
- [ ] `mysql -u mentor -p mentor -e "SHOW CREATE TABLE enrollments\G"` toont twee foreign keys met `ON DELETE CASCADE`.
- [ ] `php artisan migrate:fresh` op een tweede database (`DB_DATABASE=mentor_test`) slaagt ook.

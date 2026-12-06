<?php

declare(strict_types=1);

/*
 * The stacks, held to the mail rules the spec names - so a wrong value fails a test
 * instead of quietly dropping an invitation into the log.
 *
 * This reads the compose files as text on purpose: passing them through a YAML parser
 * would prove the parser works, and `docker compose config` is a command the gate
 * cannot run on a runner without a daemon. What a person would get wrong here is a
 * line: `MAIL_MAILER=log` in one file and not the other, a host that is not mailpit,
 * a port that is not 1025, the catcher's UI published on 0.0.0.0, or a production file
 * that ships a remote SMTP login. Those are the assertions.
 */

/**
 * The environment block of a compose file - the first one, which is the anchor every
 * service inherits - with every value trimmed of its quotes.
 *
 * Only the first block is read: a value that came from another service would prove
 * nothing about the application.
 *
 * @return array<string, string>
 */
function composeEnvironment(string $path): array
{
    $values = [];
    $indent = null;

    foreach (preg_split('/\R/', (string) file_get_contents(base_path($path))) ?: [] as $line) {
        if ($indent === null) {
            if (preg_match('/^( +)environment:\s*$/', $line, $match) === 1) {
                $indent = strlen($match[1]);
            }

            continue;
        }

        $trimmed = ltrim($line);

        // The block ends at the first line that is not indented deeper than the key.
        if ($trimmed !== '' && strlen($line) - strlen($trimmed) <= $indent) {
            break;
        }

        if (preg_match('/^([A-Z0-9_]+):\s*(.*)$/', $trimmed, $match) === 1) {
            $values[$match[1]] = trim($match[2], " \"'");
        }
    }

    return $values;
}

it('points the development stack at the catcher, over smtp, on 1025', function (): void {
    $environment = composeEnvironment('docker/compose.yml');

    expect($environment['MAIL_MAILER'] ?? null)->toBe('smtp')
        ->and($environment['MAIL_HOST'] ?? null)->toBe('mailpit')
        ->and($environment['MAIL_PORT'] ?? null)->toBe('1025')
        ->and($environment['MAIL_FROM_ADDRESS'] ?? null)->toBe('noreply@vakproef.markmeijerman.nl');
});

it('points the test stack at the catcher too, so the journey reads a real mail', function (): void {
    $environment = composeEnvironment('docker/compose.test.yml');

    expect($environment['MAIL_MAILER'] ?? null)->toBe('smtp')
        ->and($environment['MAIL_HOST'] ?? null)->toBe('mailpit')
        ->and($environment['MAIL_PORT'] ?? null)->toBe('1025');
});

it('runs a catcher in both stacks, with its web UI on the loopback interface only', function (string $file): void {
    $source = (string) file_get_contents(base_path($file));

    // The service exists at all.
    expect($source)->toContain('axllent/mailpit')
        // The UI is for the person at this machine: published on 127.0.0.1, never on
        // every interface, and on a port two checkouts can each override.
        ->and($source)->toMatch('/127\.0\.0\.1:\$\{MAILPIT[A-Z_]*PORT:-\d+\}:8025/')
        // SMTP is not published at all: the only client is another container, on the
        // compose network, at mailpit:1025.
        ->and($source)->not->toMatch('/1025:1025/');
})->with(['docker/compose.yml', 'docker/compose.test.yml']);

it('gives two checkouts, and the two stacks, their own catcher port', function (): void {
    $development = (string) file_get_contents(base_path('docker/compose.yml'));
    $testing = (string) file_get_contents(base_path('docker/compose.test.yml'));

    preg_match('/MAILPIT_PORT:-(\d+)/', $development, $first);
    preg_match('/MAILPIT_TEST_PORT:-(\d+)/', $testing, $second);

    $developmentPort = $first[1] ?? '';
    $testingPort = $second[1] ?? '';

    expect($developmentPort)->not->toBe('')
        ->and($testingPort)->not->toBe('')
        ->and($developmentPort)->not->toBe($testingPort, 'the development stack and the test stack would fight over one host port');
});

it('hands production mail to the host relay, with no remote mailbox and no login', function (): void {
    $environment = composeEnvironment('deploy/docker-compose.prod.yml');

    // This test used to read `sendmail`, and the production image carries no sendmail
    // binary: every invitation, password reset and 2FA code threw, and the first symptom
    // was a customer saying the mail never came. What it is for has not changed - no
    // third-party mailbox, no credentials in the stack - so it now reads the relay the
    // application actually hands mail to: the host's own Postfix, reachable from the
    // container as host.docker.internal.
    expect($environment['MAIL_MAILER'] ?? null)->toBe('${MAIL_MAILER:-smtp}')
        ->and($environment['MAIL_HOST'] ?? null)->toBe('${MAIL_HOST:-host.docker.internal}')
        ->and($environment['MAIL_PORT'] ?? null)->toBe('${MAIL_PORT:-25}')
        // `null` is what Laravel reads as "no login", and the default has to stay one: an
        // empty string is an authentication attempt against a relay that accepts none.
        ->and($environment['MAIL_USERNAME'] ?? null)->toBe('${MAIL_USERNAME:-null}')
        ->and($environment['MAIL_PASSWORD'] ?? null)->toBe('${MAIL_PASSWORD:-null}')
        ->and($environment['MAIL_FROM_ADDRESS'] ?? null)->toBeNull()
        // Nothing in the block may name a mailbox someone else runs: the relay is the
        // instance's own host, and a hostname that is not reachable from the bridge is a
        // value nobody can explain later.
        ->and(implode('\n', array_filter($environment, 'is_string')))->not->toContain('smtp.');
});

it('documents every mail key in .env.example, and no login anywhere', function (): void {
    $example = (string) file_get_contents(base_path('.env.example'));

    foreach (['MAIL_MAILER=smtp', 'MAIL_HOST=mailpit', 'MAIL_PORT=1025', 'MAILPIT_PORT=', 'MAILPIT_TEST_PORT='] as $line) {
        expect($example)->toContain($line);
    }

    expect($example)->toContain('MAIL_FROM_ADDRESS="noreply@vakproef.markmeijerman.nl"')
        // A username or a password for a catcher that accepts anything is a value in
        // the repository that protects nothing.
        ->and($example)->toContain('MAIL_USERNAME=null')
        ->and($example)->toContain('MAIL_PASSWORD=null');
});

/*
 * The suite itself: Mail::fake() and an array transport, so no Pest test depends on a
 * container being up. The journey in tests/e2e is the one that reads the catcher.
 */
it('keeps the suites off the catcher, however the stack is configured', function (): void {
    // The test stack's container points the application at Mailpit, because the browser
    // journey has to receive a real invitation. phpunit.xml wins over that: a suite that
    // posted to the catcher would need it up, and Mail::fake() is how a test sees a mail.
    $xml = (string) file_get_contents(base_path('phpunit.xml'));

    expect($xml)->toMatch('/<env name="MAIL_MAILER" value="array" force="true"\/>/')
        ->and(config('mail.default'))->toBe('array');
});

/*
 * The name in front of the address. .env.example carried MAIL_FROM_NAME="${APP_NAME}"
 * with nothing setting APP_NAME, so every instance mailed as the literal string
 * "${APP_NAME}" - which is what a captured mail showed, and what this test would have
 * caught. The name is the instance's brand unless a customer overrides it.
 */
it('mails under the instance brand, not an unset variable', function (): void {
    expect(config('mail.from.name'))->toBe((string) config('instance.brand'))
        ->and(config('mail.from.name'))->not->toContain('${');
});

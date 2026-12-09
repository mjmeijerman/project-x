<?php

declare(strict_types=1);

/*
 * Mail, as it ships - read as text, the same way tests/Integration/Deploy/
 * ShippedDeployPipelineTest.php reads the rest of the deploy material.
 *
 * Why this file exists: the production stack said `MAIL_MAILER: sendmail` and the image
 * carries no sendmail binary at all, so nothing in the application could ever send a
 * message. Nothing failed: no test asserted on the mailer, no boot check noticed, and the
 * first symptom was a customer saying the invitation never arrived. The assertions below
 * are the lines that make that impossible to ship again - the relay, the address that DKIM
 * signs for, and the two places that say out loud whether mail can leave.
 *
 * What no test here can prove is that Postfix, OpenDKIM and the DNS records on the box do
 * their part. That is what the dry run against a local relay and the one test message in
 * docs/runbook.md, "Mail", are for.
 */

function mailShipment(string $path): string
{
    $full = dirname(__DIR__, 3).'/'.$path;

    expect(file_exists($full))->toBeTrue("missing deploy material: {$path}");

    return (string) file_get_contents($full);
}

it('hands mail to the host relay, overridable per instance, and never to a sendmail that is not there', function (): void {
    $compose = mailShipment('deploy/docker-compose.prod.yml');

    // The relay is the host's own Postfix over the docker bridge. Each value is a
    // `${VAR:-default}`, so an instance that later points at a real ESP changes its own
    // .env and needs no pull request - and no default here is a login or a secret.
    expect($compose)->toContain('MAIL_MAILER: ${MAIL_MAILER:-smtp}')
        ->toContain('MAIL_HOST: ${MAIL_HOST:-host.docker.internal}')
        ->toContain('MAIL_PORT: ${MAIL_PORT:-25}')
        ->toContain('MAIL_USERNAME: ${MAIL_USERNAME:-null}')
        ->toContain('MAIL_PASSWORD: ${MAIL_PASSWORD:-null}')
        // No scheme: the relay is on the same machine and offers no STARTTLS, so a
        // transport waiting for an upgrade is a send that fails instead of a send.
        ->toContain('MAIL_SCHEME: ${MAIL_SCHEME:-null}')
        // The mailer this file used to name, and that this image cannot run.
        ->not->toContain('MAIL_MAILER: sendmail');

    // host.docker.internal is a name the Linux daemon does not provide by itself, and
    // every service in the stack sends mail: the queue worker sends most of it.
    expect($compose)->toContain('host.docker.internal:host-gateway')
        ->and(substr_count($compose, '<<: *prod'))->toBe(3);
});

it('leaves the from address to the instance, because DKIM signs for that domain', function (): void {
    // A from address in the shipped file is one address for every customer, and DKIM
    // alignment is per domain: the second instance would send mail signed for the first.
    expect(mailShipment('deploy/docker-compose.prod.yml'))->not->toContain('noreply@');

    $example = mailShipment('deploy/instance.env.example');

    expect($example)->toContain('MAIL_FROM_ADDRESS=noreply@vakproef.nl')
        // The stage's own address, named in the file that documents the choice: it answers
        // different mail on a different domain, and DKIM signs for whichever one is here.
        ->toContain('noreply@staging.vakproef.nl')
        // The relay is a default, and an instance that wants a real ESP sets these here.
        ->toContain('# MAIL_HOST=host.docker.internal')
        ->toContain('# MAIL_PORT=25')
        ->toContain('# MAIL_USERNAME=')
        ->toContain('# MAIL_PASSWORD=');
});

it('says at boot and in the deploy output whether mail can leave', function (): void {
    // The failure was silent: the transport threw inside a request, long after the deploy
    // said /up 200. Both places below ask the relay the same question and print the answer.
    $entrypoint = mailShipment('docker/entrypoint.sh');

    expect($entrypoint)->toContain('say_where_mail_goes')
        // The old setting, named: this image has no sendmail binary, and the warning says
        // where it looked.
        ->toContain('/usr/sbin/sendmail')
        // The probe reads the same two names the compose file sets.
        ->toContain('MAIL_HOST')
        ->toContain('MAIL_PORT');

    // A warning, never a failed boot: Postfix restarting is not a reason to take a
    // working instance down, and a deploy that rolls back over mail does exactly that.
    expect($entrypoint)->toContain('WARNING:');

    $deploy = mailShipment('scripts/deploy-instance.sh');

    expect($deploy)->toContain('mail_state')
        ->toContain('deploy: mail $(mail_state)');
});

it('writes down the path and how to send one message by hand', function (): void {
    $runbook = mailShipment('docs/runbook.md');

    // The path, one paragraph: container -> host.docker.internal:25 -> Postfix ->
    // OpenDKIM -> out.
    expect($runbook)->toContain('host.docker.internal:25')
        ->toContain('Postfix')
        ->toContain('OpenDKIM')
        ->toContain('MAIL_HOST')
        // What to check when it stops, in the order that finds the broken link first.
        ->toContain('/var/log/mail.log')
        ->toContain('default._domainkey')
        // One test message by hand, on the path the application takes.
        ->toContain('artisan tinker --execute');
});

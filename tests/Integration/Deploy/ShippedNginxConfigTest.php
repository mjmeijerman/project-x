<?php

declare(strict_types=1);

/*
 * The nginx config a deploy ships has to reach the container that serves it.
 *
 * #72 gave static files a policy of their own in deploy/nginx.conf. The live box says
 * what that was worth without this: /opt/vakproef1/nginx.conf on disk was current and
 * .deployed-tag was the new sha, and
 *
 *   docker exec vakproef1-nginx-1 grep -c file_csp /etc/nginx/conf.d/default.conf
 *
 * answered 0. The container still held the file it was created with, because compose
 * compares a service definition and never the contents of a bind mount: `up -d
 * --remove-orphans --no-build` leaves the nginx container alone, and a deploy that
 * copied a new config reported success over one nobody served. /favicon.ico answered
 * with no Content-Security-Policy at all.
 *
 * Read as text, the way the deploy pipeline test next door is read: the defect is an
 * ordering and an absence, and scripts/deploy-instance.sh is the whole answer to it. The
 * other half - that a reload reaches a browser - is scripts/deploy-dryrun.sh and the
 * curl on the instance's own port.
 */

/**
 * One shipped file, as text.
 */
function nginxShippedFile(string $path): string
{
    $contents = file_get_contents(dirname(__DIR__, 3).'/'.$path);

    if ($contents === false) {
        throw new RuntimeException(sprintf('%s cannot be read', $path));
    }

    return $contents;
}

/**
 * Where a step is in the deploy script, or a failed test naming it.
 *
 * The same reason as scriptPosition() in ShippedDeployPipelineTest.php: `strpos` answers
 * false for a step that is gone, and `false < 12` is true, so an ordering assertion over
 * two bare `strpos` calls passes when the step it was about has been deleted.
 */
function nginxStep(string $script, string $needle): int
{
    $position = strpos($script, $needle);

    if ($position === false) {
        throw new RuntimeException('scripts/deploy-instance.sh no longer contains `'.$needle.'`: the step this test is about is gone');
    }

    return $position;
}

it('validates the shipped config before it pulls an image or migrates anything', function (): void {
    $script = nginxShippedFile('scripts/deploy-instance.sh');

    // Before anything is touched, because the promise a failed step makes here is the one
    // the migration already makes: the box stays on the previous tag. A config that is
    // only validated after `up -d` has nothing left to leave alone.
    $validated = nginxStep($script, 'nginx -t');

    expect($validated)
        ->toBeLessThan(nginxStep($script, 'docker pull "$IMAGE"'))
        ->toBeLessThan(nginxStep($script, 'artisan migrate --force'))
        ->toBeLessThan(nginxStep($script, 'compose up -d --remove-orphans'));

    // The *shipped* file, mounted where the compose file mounts it, in a container that is
    // thrown away. Asking the running container would validate the file it is holding -
    // which is exactly the wrong one after a copy replaced the inode.
    expect($script)->toContain('docker run --rm -v "$DIR/nginx.conf:/etc/nginx/conf.d/default.conf:ro"');
});

it('aborts a deploy whose config nginx refuses, leaving the previous tag alone', function (): void {
    $script = nginxShippedFile('scripts/deploy-instance.sh');

    // The refusal says what was not done, and exits before the tag can be written: exit 1
    // is "deploy failed", and the workflow turns that into a red run that names the
    // instance and the tag it is still on. A message without the exit is a deploy that
    // warns and then deploys anyway.
    expect(preg_match('/refused the shipped config.*?exit 1/s', $script))
        ->toBe(1, 'a config nginx refuses has to stop the deploy, not be logged');

    // And the refused file does not stay where the next nginx restart would load it: the
    // copy already happened, and the bind mount means the container reads that path, so the
    // config this instance last served goes back on disk before the exit. Written through
    // the file (`cat ... > nginx.conf`), not moved over it, so the inode the running
    // container pinned survives.
    expect($script)->toContain('restore_last_good_config')
        ->toContain('.nginx.conf.last-good');

    expect(nginxStep($script, 'restore_last_good_config'))
        ->toBeLessThan(nginxStep($script, 'artisan migrate --force'));

    expect(preg_match('/cat "\$LAST_GOOD" > "\$DIR\/nginx\.conf"/', $script))
        ->toBe(1, 'the last good config has to be written back in place, not renamed over the bind mount');
});

it('makes the running container read the file: a reload, or a recreate when the mount is stale', function (): void {
    $script = nginxShippedFile('scripts/deploy-instance.sh');

    // A file bind mount pins an inode. rsync (and any write-temp-then-rename) puts a new
    // file in place, and from then on the path on the host and the path in the container
    // are two different files with one name: a reload re-reads the one the container
    // already has, so it would report success and change nothing. The inode is the only
    // thing that tells the two cases apart.
    expect($script)->toContain('stat -c %i')
        ->toContain('--force-recreate nginx')
        // The case that needs no downtime: the container reads the shipped file, so one
        // signal makes it re-read it. No restart of anything, no request lost.
        ->toContain('nginx -s reload');

    // Both witnesses, in the container, after the apply: "the reload exited 0" is a claim
    // about a signal, and the deploy has to answer a claim about a file - so the content the
    // container holds is compared with the sha this deploy shipped.
    expect($script)->toContain('container_config_sha')
        ->toContain('sha256sum /etc/nginx/conf.d/default.conf')
        ->toContain('"$(container_config_sha "$id")" != "$shipped_config"');

    // The inode question comes before the reload: a reload on a stale mount is the silent
    // success this whole step exists to stop.
    expect(nginxStep($script, 'stat -c %i "$DIR/nginx.conf"'))
        ->toBeLessThan(nginxStep($script, 'nginx -s reload'));
});

it('records which config is live, so an edit alone is not a no-op deploy', function (): void {
    $script = nginxShippedFile('scripts/deploy-instance.sh');

    // The idempotency check is what made a config-only change invisible: same tag, running,
    // healthy, "nothing to do" - and .deployed-tag cannot tell whether the running nginx
    // ever loaded the file next to it. The recorded config sha is what can.
    expect($script)->toContain('.deployed-nginx')
        ->toContain('applied_config')
        ->toContain('shipped_config');

    expect(preg_match(
        '/if \[ "\$TAG" = "\$previous" \] && running && healthy && \[ "\$applied_config" = "\$shipped_config" \]; then/',
        $script,
    ))->toBe(1, 'a deploy of the same tag with an edited nginx.conf has to reach the reload');

    // Written only once the config is in the container: a sha recorded before the apply is
    // a deploy that says "applied" about the file it was about to fail on.
    expect(nginxStep($script, 'printf \'%s\n\' "$shipped_config" > "$CONFIG_FILE"'))
        ->toBeGreaterThan(nginxStep($script, 'nginx -s reload'))
        ->toBeGreaterThan(nginxStep($script, '--force-recreate nginx'));
});

it('applies a config-only deploy without migrating, which would break the running app', function (): void {
    $script = nginxShippedFile('scripts/deploy-instance.sh');

    // Same tag and running means nothing in the image moved, so there is nothing to migrate -
    // and running the migration container anyway is not harmless: it boots a second copy of
    // the app on the same storage volume, clears the compiled views, and every page of the
    // running app then dies on `filemtime(): stat failed for .../framework/views/<hash>.php`.
    // A tag move recreates the app and hides it; here nothing would.
    expect($script)->toContain('so only the shipped nginx config is applied');

    expect(nginxStep($script, 'so only the shipped nginx config is applied'))
        ->toBeLessThan(nginxStep($script, 'compose run --rm --no-deps app php artisan migrate'));

    // And it ends where every deploy ends: /up under the instance's own Host header, or a
    // failure that names the instance and stops.
    expect(preg_match('/so only the shipped nginx config is applied.*?apply_nginx_config && healthy.*?deployed/s', $script))
        ->toBe(1, 'a config-only deploy has to apply the config and then prove the stack still answers');
});

it('copies the config and then runs the script that validates and applies it', function (): void {
    // The copy itself is the action's; the answer to it is the script's. Both halves are in
    // the diff's reach only as text, and the invariant is their order: a copied config that
    // nothing validates and nothing reloads is a file on a disk.
    $action = nginxShippedFile('.github/actions/deploy-instance/action.yml');

    expect($action)->toContain('deploy/nginx.conf')
        ->toContain('./deploy-instance.sh');

    expect(strpos($action, 'deploy/nginx.conf'))
        ->toBeLessThan((int) strpos($action, './deploy-instance.sh'));

    // And the operator's page says it, because the next person to edit nginx.conf by hand
    // needs the one command that makes it live.
    $runbook = nginxShippedFile('docs/runbook.md');

    expect($runbook)->toContain('nginx -s reload');
});

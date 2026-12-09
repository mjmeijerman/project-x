<?php

declare(strict_types=1);

/*
 * The deploy pipeline, held to the rules the decision in ADR-0012 names - so a wrong
 * wiring fails a test instead of a customer's night.
 *
 * Read as text on purpose, the same way tests/Integration/Security/
 * ShippedSecurityConfigurationTest.php reads the shipped compose: what goes wrong here is
 * a line. A compose file that stops taking INSTANCE makes two instances one stack; a
 * deploy workflow that loses `fail-fast: false` cancels the healthy instance when the
 * other one breaks; a tag that is `latest` instead of the commit sha deploys bytes the
 * gate never judged; an APP_KEY in the example file is a secret in the repository.
 *
 * What no test here can prove is that ghcr.io, ssh and a server do their part. That is
 * what the dry-run on a laptop and the first real deploy are for.
 */

function deployFile(string $path): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/'.$path);
}

/**
 * Where a step is in the deploy script, or a failed test naming the step.
 *
 * `strpos` answers false for a needle that is not there, and `false < 12` is true: an
 * ordering assertion over two bare `strpos` calls therefore passes when the step it
 * meant to find has been deleted, and it hands static analysis an int|false. A step that
 * is gone is a failed test here, so the comparison can only ever be about two steps that
 * both exist.
 */
function scriptPosition(string $script, string $needle): int
{
    $position = strpos($script, $needle);

    if ($position === false) {
        throw new RuntimeException('scripts/deploy-instance.sh no longer contains `'.$needle.'`: the step this test is about is gone');
    }

    return $position;
}

it('parameterises the one production compose file per instance', function (): void {
    $compose = deployFile('deploy/docker-compose.prod.yml');

    // Two instances on one host are two compose projects: this is what makes the
    // container names, the network and the volumes differ. A literal name here is two
    // customers in one stack.
    expect($compose)->toContain('name: ${INSTANCE:-vakproef}')
        // The image CI built, and the tag of the commit it built it from. No `latest`.
        ->toContain('${IMAGE_REF:-ghcr.io/mjmeijerman/project-x/app}:${IMAGE_TAG:-latest}')
        // The one published port, on the loopback: the host's nginx points a vhost here.
        // Required, never defaulted: an invented 8095 per instance is how the second
        // instance on the host was deployed on the first one's port.
        ->toContain('127.0.0.1:${APP_PORT:?')
        ->not->toContain('${APP_PORT:-')
        // Migrations are a step of the deploy, never a side effect of a container
        // starting: that is what lets a rollback be an image change.
        ->toContain('RUN_MIGRATIONS: "false"')
        // The instance's own settings arrive as a file on the server, not in git.
        ->toContain('path: ${ENV_FILE:-.env}');

    // The database's address is the host's business: an address in the file that ships
    // is an address nobody can change without a pull request.
    expect($compose)->toContain('DB_HOST: ${DB_HOST:-');
});

it('names exactly the keys an instance environment file carries', function (): void {
    $example = deployFile('deploy/instance.env.example');

    foreach ([
        'INSTANCE=',
        'TENANT=',
        'IMAGE_REF=',
        'IMAGE_TAG=',
        'APP_PORT=',
        'APP_URL=',
        // A key that is empty in the example: a filled-in one is a secret in git.
        'APP_KEY=',
        'DB_CONNECTION=',
        'DB_HOST=',
        'DB_PORT=',
        'DB_DATABASE=',
        'DB_USERNAME=',
        'DB_PASSWORD=',
        'MAIL_FROM_ADDRESS=',
    ] as $line) {
        expect($example)->toContain($line);
    }

    // The deployment's own secret, and nothing that looks like a real one: the example
    // documents the key and carries no value for it.
    expect($example)->toMatch('/^APP_KEY=$/m')
        ->and($example)->toMatch('/^DB_PASSWORD=$/m')
        // The instance's name is a name this repository does not decide once, so the
        // example names both and the compose file defaults.
        ->and($example)->toContain('vakproef1')
        ->and($example)->toContain('vakproef2');
});

it('deploys after CI is green, to both environments, and lets one failure stay local', function (): void {
    $workflow = deployFile('.github/workflows/deploy.yml');

    // The trigger: a completed run of the gate on main. `needs:` inside ci.yml would make
    // a deploy failure part of the check branch protection requires.
    expect($workflow)->toContain('workflow_run:')
        ->toContain('workflows: [ci]')
        ->toContain('types: [completed]')
        ->toContain('branches: [main]');

    // Two deploy jobs, in the one order that makes a merge prove itself: each behind its
    // own GitHub Environment - that is where the per-instance host, user and key live -
    // and production waiting for the stage. The matrix is gone and has to stay gone: it
    // runs both instances at once, which promotes nothing, and `fail-fast` only ever said
    // "one instance must not cancel the other" about two jobs that cannot overlap.
    expect($workflow)
        ->toContain('  deploy-staging:')
        ->toContain('  deploy-prod:')
        ->not->toContain('matrix:')
        ->not->toContain('fail-fast:')
        // The environment a job runs in, by the exact two lines: staging is vakproef2 and
        // production is vakproef1, and swapping them deploys the wrong tag to a customer
        // while every other assertion here still passes.
        ->toContain("    environment:\n      name: vakproef2")
        ->toContain("    environment:\n      name: vakproef1")
        // The promotion itself: production starts only after the stage succeeded.
        ->toContain('needs: [image, deploy-staging]')
        // The image has to exist before anything is touched: a deploy is a pull.
        ->toContain('docker manifest inspect');

    // The tag is the commit sha, and only a sha: a branch name or `latest` is a claim
    // about a moving target.
    expect($workflow)->toContain('head_sha')
        ->toContain('not a commit sha');

    // Names, never values: the repository carries the variable and secret names, and
    // GitHub Environments carry what they point at.
    foreach ([
        'vars.DEPLOY_HOST',
        'vars.DEPLOY_USER',
        'vars.DEPLOY_PORT',
        'vars.DEPLOY_PATH',
        'vars.APP_URL',
        'secrets.DEPLOY_SSH_KEY',
        'secrets.DEPLOY_KNOWN_HOSTS',
    ] as $reference) {
        expect($workflow)->toContain($reference);
    }

    // The GHCR login on the server uses this run's own token, scoped by
    // `packages: read`: the environments were provisioned without a long-lived PAT, so a
    // workflow that read one would deploy an empty string on the first real run.
    expect($workflow)->toContain('packages: read')
        ->toContain('ghcr-token: ${{ secrets.GITHUB_TOKEN }}')
        ->not->toContain('GHCR_TOKEN')
        ->not->toContain('GHCR_USER');

    // No address of a host in a workflow either: the host is DEPLOY_HOST, per environment.
    expect($workflow)->not->toMatch('/\b\d{1,3}(\.\d{1,3}){3}\b/');
});

it('reads no variable or secret the environments were not given', function (): void {
    // The contract: these and only these exist on vakproef1 and vakproef2. A workflow that
    // reads a name nobody created passes every YAML check and fails on the first real
    // deploy, as an empty string, in the middle of a deploy - so the names are enumerated
    // here and the files are scanned for the ones they read. GITHUB_TOKEN is the run's
    // own, minted by GitHub, never created by a person.
    $provisioned = [
        'vars.APP_URL',
        'vars.DEPLOY_HOST',
        'vars.DEPLOY_USER',
        'vars.DEPLOY_PATH',
        'vars.DEPLOY_PORT',
        'vars.INSTANCE_PORT',
        'vars.DB_DATABASE',
        'vars.DB_USERNAME',
        'vars.DB_HOST',
        'vars.REDIS_HOST',
        'vars.INSTANCE_NAME',
        'secrets.DEPLOY_SSH_KEY',
        'secrets.DEPLOY_KNOWN_HOSTS',
        'secrets.GITHUB_TOKEN',
    ];

    $read = [];

    foreach (['.github/workflows/deploy.yml', '.github/actions/deploy-instance/action.yml'] as $path) {
        preg_match_all('/\b(vars|secrets)\.([A-Z][A-Z0-9_]*)/', deployFile($path), $matches);

        foreach ($matches[2] as $index => $name) {
            $read[] = $matches[1][$index].'.'.$name;
        }
    }

    expect(array_values(array_unique($read)))->not->toBeEmpty()
        ->each->toBeIn($provisioned);
});

it('deploys only after a green gate, and never after a cancelled or failed one', function (): void {
    $workflow = deployFile('.github/workflows/deploy.yml');

    // `workflow_run` fires on every completed run of the gate, and `completed` includes
    // cancelled and failed ones. Run 47654458070 is the cost: it deployed d542952 while
    // that commit's CI had been cancelled, the image had never been pushed, and the GHCR
    // check below turned the deploy red for a reason no person caused. So every job states
    // the gate's verdict as its own condition - and a dispatch, which is a person asking
    // for a rollback and carries no conclusion of its own.
    $jobsBlock = substr($workflow, (int) strpos($workflow, "\njobs:\n"));

    preg_match_all('/^ {2}([a-z][a-z0-9_-]*):$/m', $jobsBlock, $matches);
    $jobs = $matches[1];

    // Every job, by name, in that order: `deploy-staging` then `deploy-prod` is the
    // promotion, so a job that deploys has to be one of these two.
    expect($jobs)->toBe(['image', 'deploy-staging', 'deploy-prod', 'summary'], 'a job was added or renamed without this test being read: every job that can deploy waits for the gate');

    $verdict = "github.event_name == 'workflow_dispatch' || github.event.workflow_run.conclusion == 'success'";

    // Checked per job, not by counting the string: production carries the staging result in
    // front of the same verdict, and the parenthesis that broke the count was not a weaker
    // condition. The property is the old one - every job that can deploy states the gate's
    // verdict in its own condition, so one unguarded job cannot ride along - asked once per
    // job instead of twice over the whole block.
    $ownCondition = [];
    $current = null;

    foreach (explode("\n", $jobsBlock) as $line) {
        if (preg_match('/^ {2}([a-z][a-z0-9_-]*):$/', $line, $job) === 1) {
            $current = $job[1];
            $ownCondition[$current] = '';

            continue;
        }

        // A job's own keys sit at four spaces; a step's sit deeper and are not conditions.
        if ($current !== null && str_starts_with($line, '    ') && ! str_starts_with($line, '     ')) {
            $ownCondition[$current] .= $line."\n";
        }
    }

    expect(array_keys($ownCondition))->toBe($jobs);

    foreach ($ownCondition as $job => $condition) {
        expect($condition)->toContain($verdict);
        expect($condition)->toContain('if:');
    }

    // Production is the one job with a second half: the stage has to have succeeded.
    expect($ownCondition['deploy-prod'])->toContain("needs.deploy-staging.result == 'success'");

    // `summary` still runs when the deploy job was cancelled or failed, which is why it
    // carries always() in front of the same verdict: the run that says "one instance is on
    // what" has to be the run that says "the other one is not".
    expect($jobsBlock)->toContain('if: always() && ('.$verdict.')');

    // And the second line of defence stays: a conclusion is a claim about a run, the tag is
    // a claim about the bytes that are actually in GHCR.
    expect($workflow)->toContain('docker manifest inspect');
});

it('reads one instance env, called .env, from every half of the deploy', function (): void {
    $compose = deployFile('deploy/docker-compose.prod.yml');
    $script = deployFile('scripts/deploy-instance.sh');
    $dryrun = deployFile('scripts/deploy-dryrun.sh');

    // One name, two readers. They disagreed once: the compose file read `.env`, the script
    // asked for `instance.env`, and the first real deploy stopped on a file that existed
    // under the other name (run 47655674356, both instances, `instance.env does not
    // exist`). A name is not a detail when it is the difference between a deploy and a
    // night of ssh.
    expect($compose)->toContain('path: ${ENV_FILE:-.env}')
        ->and($script)->toContain('ENV_FILE="${ENV_FILE:-.env}"')
        // The old default is gone, not shadowed by a fallback: two accepted names is the
        // same disagreement with a slower failure.
        ->and($script)->not->toContain('ENV_FILE:-instance.env')
        // A host provisioned before the rename is told what to do, not guessed at.
        ->and($script)->toContain('mv instance.env .env')
        // And the dry run writes the name the script reads, or the proof on a laptop is a
        // proof about a different file.
        ->and($dryrun)->not->toContain('instance.env')
        ->and($dryrun)->toContain('cat > "$dir/.env"');
});

it('publishes the image CI built under the commit sha, and builds no second one', function (): void {
    $ci = deployFile('.github/workflows/ci.yml');

    // The one build: the same `docker/build-push-action` step that already built the prod
    // target now also (on main) pushes it. A deploy workflow with a build step of its own
    // would ship bytes the gate did not judge.
    expect($ci)->toContain('push: ${{ env.PUSH_IMAGE == \'true\' }}')
        ->toContain('load: ${{ env.PUSH_IMAGE != \'true\' }}')
        ->toContain('tags: ${{ env.IMAGE_REF }}:${{ github.sha }}');

    $deploy = deployFile('.github/workflows/deploy.yml');

    expect($deploy)->not->toContain('build-push-action')
        ->not->toContain('docker/build-push-action');
});

it('refuses a port it was not given, and one another instance already publishes', function (): void {
    $script = deployFile('scripts/deploy-instance.sh');

    // A port is per instance, so it is read and required: this read `:-8095`, and the
    // second instance on the host was deployed on the first instance's port - the run
    // printed 'url https://vakproef2... -> 127.0.0.1:8095' for both, and one instance's
    // health check answered for the other.
    expect($script)->toContain('APP_PORT="$(env_get APP_PORT)"')
        ->not->toContain('APP_PORT:-8095')
        ->toContain('must set APP_PORT')
        // And the mistake with the port written down and wrong: the deploy asks Docker
        // who publishes it and stops, naming the instance, before anything is pulled.
        ->toContain('--filter "publish=$APP_PORT"')
        ->toContain('com.docker.compose.project')
        ->toContain('is already published by');

    // The identity is required as loudly: the application refuses an empty TENANT at
    // boot, and a deploy that says "did not come up" hides the one line that says why.
    expect($script)->toContain('TENANT="$(env_get TENANT)"')
        ->toContain('must set TENANT');
});

it('deploys with the same script a person runs, in the order the ADR names', function (): void {
    $script = deployFile('scripts/deploy-instance.sh');

    // Redis is the one thing that goes before the migration, and it has to: the app's
    // entrypoint waits for it before it runs a single artisan command, so `migrate`
    // cannot run until it is healthy. This is the step an assertion on `compose up -d`
    // used to match by accident - the redis start comes first, so the old comparison
    // measured the wrong pair of lines.
    expect(scriptPosition($script, 'compose up -d --wait redis'))
        ->toBeLessThan(scriptPosition($script, 'artisan migrate --force'));

    // A deploy that starts the new containers before migrating has no previous tag to
    // fall back to when the migration is the thing that broke: `up -d --remove-orphans`
    // is the start of the new stack, and it comes after the migration.
    expect(scriptPosition($script, 'artisan migrate --force'))
        ->toBeLessThan(scriptPosition($script, 'compose up -d --remove-orphans'));

    // The previous tag is what a rollback needs, and the only record of what is live.
    expect($script)->toContain('.deployed-tag')
        ->toContain('flock')
        // The health check sends the instance's own Host header: a stack that answers
        // under a name that is not its APP_URL is a stack with the wrong APP_URL (PW-12).
        ->toContain('Host: $APP_HOST')
        ->toContain('rolling $INSTANCE back');

    // Nothing here may read a value out of the environment file by sourcing it: that file
    // holds the customer's password and is not a script.
    expect($script)->not->toContain('source ');
});

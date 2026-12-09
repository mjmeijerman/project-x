<?php

declare(strict_types=1);

/*
 * Staging first, production second, and never the other way round.
 *
 * Why this is a test and not a sentence in the runbook: the two instances share one host
 * and one Postfix (docs/backlog.md has the risk), and a merge now reaches
 * https://staging.vakproef.nl before it reaches https://vakproef.nl. That order lives in
 * exactly one place - `deploy-prod`'s `needs:` in .github/workflows/deploy.yml - and the
 * edit that breaks it is a quiet one: turning the two deploy jobs back into one matrix, or
 * dropping the `needs:` while "fixing" a skipped job, deploys straight to a customer with
 * staging never tried. Nothing else in the repository can see the difference, because the
 * workflow only exists on GitHub.
 *
 * What this test does NOT prove: it reads the YAML, it does not run a deploy. It cannot
 * know that the DEPLOY_SSH_KEY of the vakproef1 environment opens the vakproef1 host, that
 * the environment named here exists at all, or that GitHub honours `needs:` - that is
 * GitHub's job, and a real deploy is the only proof of the rest. What it does prove is
 * that the ordering is written down where the next edit has to argue with it.
 *
 * Read as text, the same way tests/Integration/Deploy/ShippedDeployPipelineTest.php reads
 * the deploy material: what goes wrong here is a line, and a YAML library would only make
 * the failure harder to read.
 */

/**
 * One file that ships with the repository, as text.
 */
function deployWorkflowFile(string $path): string
{
    $full = dirname(__DIR__, 2).'/'.$path;

    if (! is_file($full)) {
        throw new RuntimeException(sprintf('missing deploy material: %s', $path));
    }

    return (string) file_get_contents($full);
}

/**
 * The same file with its full-line `#` comments removed, because this repository explains
 * its workflows at length and prose is not configuration: a sentence about `needs:` must
 * neither satisfy this test nor break it.
 */
function deployWorkflowConfiguration(): string
{
    return (string) preg_replace('/^[ \t]*#.*$/m', '', deployWorkflowFile('.github/workflows/deploy.yml'));
}

/**
 * Every job under `jobs:`, keyed by its name, as its own block of lines.
 *
 * A job starts at a two-space `name:` line under `jobs:` and runs to the next one, which is
 * what makes it possible to assert on one job without the rest of the file answering for
 * it. Lines are trimmed and blank ones dropped: a re-indent is not a change of meaning,
 * and a test that fails on one is a test people delete.
 *
 * @return array<string, array<int, string>>
 */
function deployWorkflowJobs(string $workflow): array
{
    $jobsAt = strpos($workflow, "\njobs:\n");

    if ($jobsAt === false) {
        throw new RuntimeException('.github/workflows/deploy.yml no longer has a top-level `jobs:` block');
    }

    $blocks = [];
    $current = null;

    foreach (explode("\n", substr($workflow, $jobsAt)) as $line) {
        if (preg_match('/^ {2}([a-z][a-z0-9_-]*):$/', $line, $match) === 1) {
            $current = $match[1];
            $blocks[$current] = [];

            continue;
        }

        if ($current === null) {
            continue;
        }

        $trimmed = trim($line);

        if ($trimmed !== '') {
            $blocks[$current][] = $trimmed;
        }
    }

    if ($blocks === []) {
        throw new RuntimeException('no jobs found under `jobs:` in .github/workflows/deploy.yml');
    }

    return $blocks;
}

/**
 * The value of the first line that starts with `$key:` in a job block, or null.
 *
 * @param  array<int, string>  $lines
 */
function deployJobValue(array $lines, string $key): ?string
{
    foreach ($lines as $line) {
        if (str_starts_with($line, $key.':')) {
            return trim(substr($line, strlen($key) + 1));
        }
    }

    return null;
}

/**
 * The name of the GitHub Environment a job runs in: `environment:` may be a scalar or a
 * mapping whose `name:` is the next line, and both spellings mean the same thing.
 *
 * @param  array<int, string>  $lines
 */
function deployJobEnvironment(array $lines): ?string
{
    foreach ($lines as $index => $line) {
        if (! str_starts_with($line, 'environment:')) {
            continue;
        }

        $inline = trim(substr($line, strlen('environment:')));

        if ($inline !== '') {
            return $inline;
        }

        return isset($lines[$index + 1]) && str_starts_with($lines[$index + 1], 'name:')
            ? trim(substr($lines[$index + 1], strlen('name:')))
            : null;
    }

    return null;
}

/**
 * The jobs a job waits for, whichever spelling `needs:` uses: one name or a flow list.
 *
 * @param  array<int, string>  $lines
 * @return array<int, string>
 */
function deployJobNeeds(array $lines): array
{
    $value = deployJobValue($lines, 'needs');

    if ($value === null) {
        return [];
    }

    return array_values(array_filter(array_map(
        static fn (string $name): string => trim($name, " []'\""),
        explode(',', trim($value, '[]')),
    ), static fn (string $name): bool => $name !== ''));
}

it('deploys staging first and production only when staging succeeded', function (): void {
    $jobs = deployWorkflowJobs(deployWorkflowConfiguration());

    // The failure this pins: the two deploy jobs back in parallel, or in one matrix, which
    // is how they were before a merge promoted anything at all.
    expect(array_keys($jobs))->toContain('deploy-staging')
        ->toContain('deploy-prod')
        ->not->toContain('deploy');

    // `deploy-prod` waits for the stage, and it is the only thing that says so: without
    // this line the two run together and a customer gets a tag staging never ran.
    expect(deployJobNeeds($jobs['deploy-prod']))->toContain('deploy-staging');

    // And the other direction, so a `needs:` added the wrong way round is caught too: the
    // stage never waits for production, which would make the promotion a deadlock.
    expect(deployJobNeeds($jobs['deploy-staging']))->not->toContain('deploy-prod');

    // A matrix is the old shape of this file: one job over both customers, in parallel, and
    // the reason `needs:` cannot be expressed there at all.
    expect($jobs['deploy-prod'])->not->toContain('matrix:')
        ->and($jobs['deploy-staging'])->not->toContain('matrix:')
        ->and($jobs['deploy-prod'])->not->toContain('fail-fast:');
});

it('sends staging to vakproef2 and production to vakproef1', function (): void {
    $jobs = deployWorkflowJobs(deployWorkflowConfiguration());

    // The GitHub Environments are the instances: vakproef2 is staging.vakproef.nl,
    // vakproef1 is vakproef.nl. Swapping them is a deploy of the wrong tag to a customer,
    // from a workflow that still looks right.
    expect(deployJobEnvironment($jobs['deploy-staging']))->toBe('vakproef2')
        ->and(deployJobEnvironment($jobs['deploy-prod']))->toBe('vakproef1');

    // The action call names the same instance as the environment it runs in: the instance
    // name is what the deploy script prints and what the server's directory is called, so
    // a copy-pasted job that kept the other name deploys into the other directory.
    expect($jobs['deploy-staging'])->toContain('instance: vakproef2')
        ->and($jobs['deploy-staging'])->not->toContain('instance: vakproef1')
        ->and($jobs['deploy-prod'])->toContain('instance: vakproef1')
        ->and($jobs['deploy-prod'])->not->toContain('instance: vakproef2');

    // Both still deploy the one tag the image job resolved, never a second build and never
    // `latest`.
    expect($jobs['deploy-staging'])->toContain('tag: ${{ needs.image.outputs.tag }}')
        ->and($jobs['deploy-prod'])->toContain('tag: ${{ needs.image.outputs.tag }}');
});

it('keeps the gate verdict and the tag check in front of both jobs', function (): void {
    $workflow = deployWorkflowConfiguration();
    $jobs = deployWorkflowJobs($workflow);

    // Neither deploy may run off a cancelled or failed gate: `workflow_run` fires on every
    // completed run, and a run that was cancelled has no image in GHCR.
    expect(deployJobValue($jobs['deploy-staging'], 'if'))
        ->toContain("github.event.workflow_run.conclusion == 'success'")
        ->and(deployJobValue($jobs['deploy-prod'], 'if'))
        ->toContain("github.event.workflow_run.conclusion == 'success'");

    // Production's condition also names the staging result. `needs:` alone would already
    // skip it, but this is the line that keeps a later `always()` from overriding the
    // promotion - a job that runs over a red stage is the one thing this file must not do.
    expect(deployJobValue($jobs['deploy-prod'], 'if'))->toContain("needs.deploy-staging.result == 'success'");

    // The image job still proves the tag exists before either instance is touched.
    expect($workflow)->toContain('docker manifest inspect')
        ->and($jobs['deploy-staging'])->toContain('needs: image')
        ->and(deployJobNeeds($jobs['deploy-prod']))->toContain('image');

    // Deploys queue, never cancel: a half-cancelled deploy is a half-migrated instance.
    expect($workflow)->toContain('cancel-in-progress: false');

    // The summary runs even when a deploy was skipped, and it needs both jobs, so it is the
    // job that can say which instance is on what.
    expect(deployJobNeeds($jobs['summary']))->toContain('deploy-staging')
        ->and(deployJobNeeds($jobs['summary']))->toContain('deploy-prod')
        ->and(deployJobValue($jobs['summary'], 'if'))->toContain('always()');
});

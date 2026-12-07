<?php

declare(strict_types=1);

/*
 * The dependency automation, read as text, plus the one thing text cannot say: that the
 * decision it relies on actually answers allow / wait / refuse for the cases that matter.
 *
 * Written because the failure here is silent and expensive in a way nothing else in this
 * repository is. This repository has no branch protection and no rulesets
 * (`gh api repos/mjmeijerman/project-x/rules/branches/main` answers `[]`,
 * `/branches/main/protection` answers 404), so nothing outside .github decides whether a
 * dependency pull request may merge: `.github/workflows/dependabot-automerge.yml` does,
 * by reading the check runs of the head commit. A merge to main then builds the production
 * image and deploys both customers (ADR-0012), which is why the gate that has to be green
 * is the whole gate.
 *
 * The four properties held here are the ones a well-meaning edit breaks without noticing:
 *
 *  - `pull_request_target` never appears: this workflow merges, so the code it runs must
 *    never be the pull request's own;
 *  - `gh pr merge --auto` never appears: with no protection there are no conditions to
 *    wait for, so it merges immediately - the trap this workflow exists to avoid;
 *  - the merge is pinned to the commit the verdict judged (`--match-head-commit`) and is
 *    unreachable unless the decision said allow;
 *  - the required check names are exactly ci.yml's job names, and ci.yml can be dispatched
 *    on main - the one thing that makes a GITHUB_TOKEN merge build and deploy at all.
 *
 * The decision script is proved by running it: .github/scripts/dependabot-decision.test.sh
 * is the shell half (thirteen cases, no GitHub, no token), and it runs inside `make ci`
 * because this test runs it.
 *
 * The workflow's own step bodies are proved the same way by
 * .github/scripts/dependabot-automerge-step.test.sh, also run from here: they are pulled
 * out of the YAML and executed under `bash -e`, the shell GitHub uses, so a step that
 * dies on a deliberately non-zero exit cannot pass as a decision.
 */

use Illuminate\Support\Facades\Process;

/**
 * One file that ships with the repository, as text.
 */
function dependencyAutomationFile(string $path): string
{
    $contents = file_get_contents(base_path($path));

    if ($contents === false) {
        throw new RuntimeException(sprintf('%s cannot be read', $path));
    }

    return $contents;
}

/**
 * The same file with its `#` comments removed. A rule about what a workflow *does* must
 * not be satisfied - or broken - by a sentence describing it: this repository explains
 * its workflows at length, and prose is not configuration.
 */
function dependencyAutomationWithoutComments(string $path): string
{
    return (string) preg_replace('/^[ \t]*#.*$/m', '', dependencyAutomationFile($path));
}

it('decides allow, wait or refuse on the cases a merge gate has to survive', function (): void {
    $run = Process::path(base_path())->run('bash .github/scripts/dependabot-decision.test.sh');

    if ($run->exitCode() !== 0) {
        $this->fail("dependabot-decision.test.sh failed (exit {$run->exitCode()}):\n".$run->output().$run->errorOutput());
    }

    // The shell test names its own verdicts; a silently empty run must not pass as green.
    expect($run->output())
        ->toContain('dependabot-decision: ')
        ->toContain('cases passed')
        ->not->toContain('FAIL');
});

it('keeps every ecosystem this repository has on the weekly window', function (): void {
    $config = dependencyAutomationFile('.github/dependabot.yml');

    expect($config)->toContain('version: 2');

    // One entry per ecosystem that actually exists here: composer.json, package.json,
    // the Dockerfiles and compose files, and the workflows.
    foreach (['composer', 'npm', 'github-actions'] as $ecosystem) {
        expect($config)->toContain("package-ecosystem: {$ecosystem}");
    }

    // Docker twice, because a directory is a unit: docker/Dockerfile with the stacks it
    // runs, and deploy/docker-compose.prod.yml with the images the customers' hosts run.
    expect(substr_count($config, 'package-ecosystem: docker'))->toBe(2)
        ->and($config)->toContain('directory: /docker')
        ->and($config)->toContain('directory: /deploy');

    // Weekly everywhere: four ecosystems a day is a gate run each, and a run costs the
    // browser journey.
    expect(substr_count($config, 'interval: weekly'))->toBe(5);
});

it('groups patch and minor updates, and leaves majors out of every group', function (): void {
    $config = dependencyAutomationFile('.github/dependabot.yml');

    // Grouping is what makes one ecosystem one pull request; `update-types` is what keeps
    // a major bump out of it, so it cannot ride into main inside a green patch batch.
    expect($config)
        ->toContain('update-types: [minor, patch]')
        ->not->toContain('semver-major');

    // Three groups, all restricted to minor and patch: composer, npm and actions. Docker is
    // on purpose - a base image bump changes the shipped image and gets its own PR.
    expect(substr_count($config, 'update-types: [minor, patch]'))->toBe(3);
});

it('never merges without a verdict, and never merges the pull request\'s own code', function (): void {
    $workflow = dependencyAutomationWithoutComments('.github/workflows/dependabot-automerge.yml');

    // The trap, in two spellings: auto-merge has nothing to wait for here, and
    // pull_request_target would run the dependency's own file with a write token.
    expect($workflow)
        ->not->toContain('pull_request_target')
        ->not->toContain('--auto')
        ->not->toContain('merge --auto');

    // The checkout is the base commit, not the merge ref.
    expect($workflow)->toContain('ref: ${{ github.event.pull_request.base.sha }}');

    // Only the bot, only this repository, and the decision comes from the tested script.
    expect($workflow)
        ->toContain("github.event.pull_request.user.login == 'dependabot[bot]'")
        ->and($workflow)->toContain('bash .github/scripts/dependabot-decision.sh');

    // The merge is behind the decision and pinned to the commit the decision judged: a
    // push while waiting cannot be merged on the previous commit's green.
    expect($workflow)
        ->toContain("if: steps.gate.outputs.decision == 'allow'")
        ->and($workflow)->toContain('--match-head-commit')
        ->and($workflow)->toContain('--squash');
});

it('waits for the check names ci actually publishes', function (): void {
    $ci = dependencyAutomationWithoutComments('.github/workflows/ci.yml');
    $workflow = dependencyAutomationWithoutComments('.github/workflows/dependabot-automerge.yml');

    // The names are the contract between the two files, because nothing else (no branch
    // protection, no ruleset) knows them. A renamed job makes the automerge workflow wait
    // forever, which is safe - and still a bug, so it fails here first.
    preg_match_all('/^ {4}name: (\S+)$/m', $ci, $jobs);
    preg_match('/REQUIRED_CHECKS: (.+)$/m', $workflow, $required);

    expect($jobs[1])->not->toBe([])
        ->and($required[1] ?? '')->not->toBe('');

    $fromCi = $jobs[1];
    $fromWorkflow = array_values(array_filter(explode(' ', trim($required[1] ?? ''))));

    sort($fromCi);
    sort($fromWorkflow);

    expect($fromWorkflow)->toBe($fromCi);
});

it('reads a refused verdict as a decision, not as a crash', function (): void {
    // The failure this pins: dependabot-decision.sh answers 0 allow, 10 wait, 20 refuse,
    // the step runs under `bash -e`, so `output=$(...)` followed by `status=$?` ended the
    // step on the non-zero substitution. Every Dependabot pull request went red with
    // "Process completed with exit code 20", no summary was written, and nothing merged -
    // including ten open pull requests, which is how this was found.
    $run = Process::path(base_path())->run('bash .github/scripts/dependabot-automerge-step.test.sh');

    if ($run->exitCode() !== 0) {
        $this->fail("dependabot-automerge-step.test.sh failed (exit {$run->exitCode()}):\n".$run->output().$run->errorOutput());
    }

    expect($run->output())
        ->toContain('cases passed')
        ->not->toContain('FAIL');

    $workflow = dependencyAutomationWithoutComments('.github/workflows/dependabot-automerge.yml');

    // The exit code is captured as a value. A bare `status=$?` after a command
    // substitution is the bug, and it is invisible until a refusal meets `-e`.
    expect($workflow)
        ->toContain('|| status=$?')
        ->not->toMatch('/^[ \t]*status=\$\?[ \t]*$/m');

    // A refused major explains itself in green, because the merge is still gated on allow.
    expect($workflow)
        ->toContain('::notice::not merging:')
        ->toContain("if: steps.gate.outputs.decision == 'allow'");
});

it('can build and deploy a merge no push event announced', function (): void {
    $ci = dependencyAutomationFile('.github/workflows/ci.yml');
    $workflow = dependencyAutomationWithoutComments('.github/workflows/dependabot-automerge.yml');

    // A merge made with GITHUB_TOKEN starts no workflow runs, so without a dispatch
    // trigger on ci the squashed commit sits on main unbuilt and undeployed while every
    // check on the pull request is green. The dispatch trigger and the publish condition
    // are one property, in two files.
    expect($ci)
        ->toContain('workflow_dispatch:')
        ->toContain('workflow_dispatch ] && [ "${{ github.ref }}" = refs/heads/main ]');

    expect($workflow)->toContain('gh workflow run ci.yml');
});

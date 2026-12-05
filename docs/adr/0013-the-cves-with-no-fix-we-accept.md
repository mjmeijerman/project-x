# 13. 72 HIGH and 1 CRITICAL, and not one of them fixable

- **Status:** Accepted
- **Date:** 2026-12-05
- **Deciders:** Mark Meijerman

## Context

`PW-18` (Medium, from the pentest in `docs/security/README.md`): the base image a shipped
release is built on carries known vulnerabilities - the first run counted 236 HIGH and 4
CRITICAL, and every release built on that base carries them.

The number is not the finding; the absence of anyone looking is. `scripts/image-cve-gate.sh`
now scans the built image with a pinned Trivy, run as `make cve` in the workflow's browser
job - the job branch protection actually requires - and the retest measured the same image
through it: `CRITICAL 1 / 0 fixable`, `HIGH 72 / 0 fixable`, one accepted CVE with no fix
published (`CVE-2026-6653`, `libxml2`). `composer audit` is clean, which is the half of the
supply chain we do choose.

Zero fixable is a state, not a property: the 72 are advisories Debian has not patched yet
in packages the base image needs (`libc`, `openssl`, `libxml2` and their long tail). The
gate fails on *fixable* findings, deliberately - a count that never moves is a gate somebody
switches off, and the fixable count is the one number a rebuild changes. It went from 7
fixable HIGH to 0 when the base was refreshed, which is what makes it the right number to
watch.

What is left is a set of CVEs with no version to install. Removing them means removing the
packages or replacing the base distribution, and both are bigger decisions than a scan.

## Decision

The accepted set is: advisories in the base image that have no fixed version, at the counts
the gate reports on the current image. They are accepted risk, re-measured on every
rebuild, and the counts travel with the pull request that changes the image.

The gate keeps its budgets at `CVE_MAX_FIXABLE_CRITICAL=0` and `CVE_MAX_FIXABLE_HIGH=0`: a
finding with a fix is not accepted, ever, and the build stops until the base is refreshed.

## What would change the decision

1. A fix is published for a package in the set. The gate fails on its own at the next
   build - that is the design, not a change to it: rebuild the base and the number returns
   to zero.
2. A CVE in the set becomes reachable through our own code paths (a parser we call, a
   library a request reaches), in which case it stops being "a package we do not exercise"
   and becomes a mitigation with its own pull request - remove the dependency, or pin a
   patched fork.
3. The unfixable CRITICALs grow past one, or a second one joins `libxml2` in a package that
   handles something a visitor uploads - the reason the single CRITICAL is tolerable is
   that the only uploads an instance takes are images, re-encoded through GD, so nothing we
   ship parses an uploaded document with it.
4. A distroless or newer distribution base makes the set smaller without losing anything we
   need. That is a change of base image and of this ADR, priced separately.

Measured by: `CVE_REPORT=/tmp/trivy.json ./scripts/image-cve-gate.sh vakproef/app:prod`
prints the counts and `PASSED`, and `composer audit` prints `No security vulnerability
advisories found.` The scan runs as `make cve` in `make ci-browser`, and again by hand when
a release is cut; it is not part of `make ci`, because it needs the scanner image pulled
from the network and a laptop that is offline should fail at "could not scan" rather than
make the whole gate look red.

## Consequences

Easier: a release is never blocked by a number nobody can move, and the number that can be
moved is zero, so a red gate always means a rebuild is available.

Harder: "0 fixable" is a fact about today's advisory database, and the 72 will move on their
own between two builds of the same commit. A reader who compares two reports has to know
that, and a reviewer who sees the count fall is seeing Debian's work, not ours.

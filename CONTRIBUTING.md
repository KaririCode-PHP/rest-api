# Contributing

## Gates

```bash
composer install     # from composer.lock: kariricode/http, kariricode/hateoas, kariricode/exception, kariricode/contract
kcode init           # install the toolchain pinned in devkit.php into .kcode/
composer security    # full gate with the owner documents below
composer check       # cs-check, phpstan (max), psalm (1), complexity, perf-audit, the suites, mutation
composer coverage    # enforce the line floors with PCOV or Xdebug
composer sbom        # CycloneDX 1.5 SBOM
kcode assure --profile=fast   # while working: style, analysis, complexity, loop audit
```

[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`) installs the tools and runs this repository's configs. Install admitted 1.14.0 on PHP 8.4 and verify its signed tag, source commit, published SHA-256 and attestation. The instruction lane needs Valgrind (`composer perf-cachegrind`). Mutation testing needs pcov or Xdebug. `kcode assure --plan` prints the controls `devkit.php` selects for `kcode assure`.

The suites need no service: the unit suite builds requests with kariricode/http, and the conformance suite reads `src/` with the PHP parser that comes with the toolchain.

## Security and assurance

Use a clean Linux checkout. Run security after installation and before
generating coverage, style or mutation caches. The trusted runner provides
the absolute paths in `KCODE_SECURITY_CONFIG` and `KCODE_SECURITY_POLICY`
and their independent SHA-256 values in `KCODE_SECURITY_CONFIG_SHA256` and
`KCODE_SECURITY_POLICY_SHA256`. Follow the
[Devkit owner document schema](https://github.com/KaririCode-PHP/devkit/blob/v1.14.0/docs/security/SECURITY-SCAN.md).
Require the two Composer providers, Psalm taint, Gitleaks and both Semgrep
providers. CI provisions those tools and the low threshold in its runner
directory. Review workflow changes as part of the trust boundary. An
independently administered release must supply its own approved pins.

`composer security-basic` is a local diagnostic subset. Missing owner
documents or incomplete providers block `composer security`. The source
digest covers `git ls-tree -r -z HEAD` including the workflows and tests.
Run `kcode assure --profile=standard` before pushing, in addition to the
security gate and `composer perf-cachegrind` on the baseline PHP build.

## Code rules (KaririCode Specification 4.8.1)

- **Files.** `declare(strict_types=1)`, one type per file, PSR-4, PER Coding Style.
- **Type docblocks.** Each states the domain role, its preconditions, thread-safety and side effects, a usage example and references (§17), and one tier of §32.3. The conformance suite checks the markers.
- **Prohibited.** Zero-argument getters, setters, `toArray()`/`fromArray()`, magic methods, static state, inheritance other than an exception's family base, error suppression with `@`, patterns anchored with `$`, positional arguments in a call of three or more.
- **Immutability.** Every class is final and readonly, but the exceptions. A part holds its settings, checked in its constructor, and nothing of a request.
- **The RFCs.** A rule of SPEC-001 cites the section of RFC 9110, RFC 6585 or RFC 9457 it follows, and a test checks it; a field from the client is read by its grammar, within a size limit.
- **Leniency.** The Accept header may be disregarded; a precondition or content out of its grammar is refused (ADR-002, ADR-003).
- **Exceptions.** Each code has its own final class on the kariricode/exception base of its family, with the status that answers it and the header fields that status needs: its private constructor fixes the `RestCode` case, and each named constructor states one rule and takes no text from its caller (§8.4; ADR-005, ADR-006). A message never repeats what the client sent. A new code takes the next free number of its range, with its class.
- **Complexity.** Cyclomatic ≤ 10, cognitive ≤ 15, nesting ≤ 3, parameters ≤ 4 (§13). `tools/complexity-baseline.json` lists accepted breaches with their reasons; it may only shrink.
- **Tests.** Every bug fix ships with a test that fails without it.

## Decisions and releases

- **ADRs** go in `docs/adr/` with Status, Date, and the sections Context, Decision, Consequences, Alternatives Considered and References, in that order.
- **Commits** follow Conventional Commits.
- **Releases** follow Semantic Versioning. Tags should be signed (`git tag -s`).

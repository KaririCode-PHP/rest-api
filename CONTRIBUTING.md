# Contributing

## Gates

```bash
composer install     # from composer.lock: kariricode/http, kariricode/hateoas, kariricode/exception, kariricode/contract
kcode init           # install the toolchain pinned in devkit.php into .kcode/
composer check       # cs-check, phpstan (max), psalm (1), complexity, perf-audit, the suites, mutation
composer security    # audit of the runtime and the toolchain, secret scan
composer sbom        # CycloneDX 1.5 SBOM
kcode assure --profile=fast   # while working: style, analysis, complexity, loop audit
```

[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`) installs the tools and runs this repository's configs. Install 1.9.0 on PHP 8.4 and check it against its published SHA-256. The instruction lane needs Valgrind (`composer perf-cachegrind`). Mutation testing needs pcov or Xdebug. `kcode assure --plan` prints the controls `devkit.php` selects for `kcode assure`.

The suites need no service: the unit suite builds requests with kariricode/http, and the conformance suite reads `src/` with the PHP parser that comes with the toolchain.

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

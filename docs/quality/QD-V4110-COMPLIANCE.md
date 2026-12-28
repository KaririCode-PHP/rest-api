# QD-V4110-COMPLIANCE: kariricode/rest-api

Quality record of version 2.4.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`ff9dedf6e`](https://github.com/KaririCode-PHP/rest-api/commit/ff9dedf6e289d565f05f91d824d9568abac62754),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The next commit adds these results and changes nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 74 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 194 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 46 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | rest-api-request: 13,060,476 opcache (-5.38%), 17,568,476 jit (-10.91%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 545 tests, 1,978 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 100.00% (634 of 634), domain 100.00% (455 of 455); branches: 99.66% (888 of 891), domain 99.59% (730 of 733); counted on a copy of `src/` in which the 46 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 99%, 1,367 mutants, 10 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 35 tests, 364 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 139 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 56 run, 1 illustrative | pass |

## Reproduction

[CI run 52409084506](https://github.com/KaririCode-PHP/rest-api/actions/runs/52409084506) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`ff9dedf6e289d565f05f91d824d9568abac62754`. The reviewer is an AI agent (Claude) that wrote
one of the changes, the first version of the limits for patch documents, and none of the others.
Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | This review compared the README, SECURITY.md, SPEC-001 and the 2.4.0 section of the changelog with the code, and ran the examples of the README. It had two comments corrected that did not show the real output, and had the texts say which versions of the other KaririCode packages come with Exception 3, when two formats have the same entity tag, which preconditions a required one accepts, and how much memory decoded content needs. |
| G3: a manual review for P0 issues | Accepted, no P0 | No critical defect is known at this commit. Apart from the limits of a patch document, only comments and one equivalent check of digits have changed under src/ since 2.3.1. The JSON:API reader is bounded: with kariricode/hateoas 3.2 its time and memory grow with the size of the document, in seven shapes of up to 1 MiB. The review found that a patch could ask for far more work than its size shows; the correction is in this commit, 200,000 random patches give the same result or the same error as before it, and the slowest patch of 1 MiB that the review could make ends in under three seconds. The preconditions, the limits of request content, forged, foreign and expired cursors and the content negotiation held against hostile input. |
| G4: the declared levels have evidence | Accepted | Seven of the eight rows of the ASVS 5.0 map in SECURITY.md, among them all rows of level 1, the declared level, were checked against the code and the tests they name: they show what the row says. The eighth, on secrets, asks for evidence from the operation of the application and says so. ARFA 1.3 level 1 and ASVS 5.0 level 1 agree in composer.json, README and SPEC-001. |

The reviewer wrote the first version of the correction for patch documents; the agent that prepares the release read, changed and committed it, and the reviewer then checked the commit. The review ran on PHP 8.4.21 with messages in memory, without a web server in front, and did not repeat the complete test suite, static analysis or mutation testing. A handler still has to make its write conditional in the store when two requests may arrive together, and to check the rules of the resource on the result of a patch; the README says both. Four follow-up points, none of them new in 2.4.0, are kept in a public issue.

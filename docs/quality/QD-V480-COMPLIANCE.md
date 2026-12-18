# QD-V480-COMPLIANCE: kariricode/rest-api

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `b74ccb2f5500c238d263fabab05a72bf010f2c2e`
(2026-12-18), [run 50324767277](https://github.com/KaririCode-PHP/rest-api/actions/runs/50324767277), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 2.2.0, released from this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 62 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 151 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 38 file(s) in 44 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4) | rest-api-request 13,353,838 (opcache, −2.67%) and 14,747,214 (jit, −10.42%) instructions per steady pass against 2.1.0 measured on the same build, with HAL-FORMS among the formats offered, PHP 8.4.29, with `opcache.file_update_protection=0`; a pass serves 100 requests: 50 reads negotiated and rendered as HAL with their ETag, 10 of them revalidated to a 304, and 50 updates checked against If-Match with a JSON body (local run; ADR-007) | pass |
| Unit tests | `composer test` | every suite passes, none skipped; failOn* set | 484 tests, 1598 assertions | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 100%, mutation code coverage 100%, 0 escaped, 1 timed out | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 15 examples: 14 passed, 0 failed, 1 illustrative not run. | pass |
| SBOM | `composer sbom` | a CycloneDX 1.5 document | 119 components (10 runtime, 0 development, 112 toolchain), 0 unresolved requirements | pass |

PHPStan and Psalm run without a baseline, and the complexity baseline
(`tools/complexity-baseline.json`) and the `perf:audit` baseline are empty.
Mutation testing runs over the unit suite. No mutant escapes: the default
`private: false` of `CachePolicy::fresh()`, which escaped in 2.1.0 because
only a data provider called it, is now written in a test body. The ones
that escaped while the suite was written pointed at redundant code (a float weight, a trim the PSR-7
messages already apply, the bounds of a depth already checked), which was
removed, or at missing cases (a body one byte beyond a chunk, ranges that
repeat, `*/json`), which were added.

## The documents

| Document | Edition | Checked by |
|---|---|---|
| RFC 9110, content negotiation | June 2022, §12 | `NegotiatorTest`, `MediaTypeTest`, `ResponderTest` |
| RFC 9110, validators and conditional requests | June 2022, §8.8, §13 | `EntityTagTest`, `PreconditionsTest`, `ResponderTest` |
| RFC 6585, 428 | April 2012, §3 | `PreconditionsTest`, `RestProblemMiddlewareTest` |
| RFC 9457, problem details | July 2023, §3 | `RestProblemMiddlewareTest` |
| RFC 8259 and RFC 6839, JSON content | December 2017; January 2013 | `JsonBodyTest` |
| JSON:API, request documents | 1.1, "Creating Resources", "Updating Resources" | `JsonApiBodyTest` |
| HAL-FORMS | working draft, last updated September 2025 | `ResponderTest` |
| RFC 9111, caching | June 2022, §5.2.2 | `CachePolicyTest`, `ResponderTest` |
| RFC 5789, RFC 7396, RFC 6902 and RFC 6901, PATCH | March 2010; October 2014; April 2013 | `PatchBodyTest` |
| JSON:API, `ext` and `profile` | 1.1, "Content Negotiation" | `NegotiatorTest`, `JsonBodyTest` |
| RFC 9745 and RFC 8594, Deprecation and Sunset | March 2025; May 2019 | `DeprecationMiddlewareTest` |
| RFC 9727, RFC 9264 and RFC 8631, the API catalog | June 2025; July 2022; July 2019 | `ApiCatalogTest` |

## Reproduction

CI repeats every row above on each push to `main` and on pull requests
([run 50324767277](https://github.com/KaririCode-PHP/rest-api/actions/runs/50324767277)), and runs the suites on PHP 8.5 with the lowest
dependencies, except the instruction counts, which need Valgrind and the
PHP build of the baseline: `composer perf-cachegrind` repeats them locally
(ADR-007).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |

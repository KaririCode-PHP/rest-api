# ADR-006 — One Final Class per Failure

**Status:** Accepted (2.0.0; amends ADR-005)
**Date:** 2026-12-18

## Context

KaririCode Specification 4.8.1 §8.4 (errata E-073 to E-076) settles the
shape of a failure: each failure a component raises is a final class on
the base of its family; its private constructor fixes the code; each
public static named constructor states one rule and takes no text from its
caller. E-047 keeps what a client sent out of messages.

kariricode/rest-api 1.0.0 kept three classes for nine codes (ADR-005).
`RequestRejectedException` carried seven codes, and two of its named
constructors, `malformedContent()` and `RestConfigurationException::
invalidSetting()`, took the rule as text from their callers, so one
constructor stood for up to eight rules.

## Decision

- **One final class per code.** `RequestRejectedException` becomes an
  interface of 4500–4506, implemented by seven final classes:
  `NotAcceptableException` (4500), `UnsupportedMediaTypeException` (4501),
  `ContentTooLargeException` (4502), `MalformedContentException` (4503),
  `PreconditionRequiredException` (4504),
  `UnsupportedContentCodingException` (4505) and
  `MalformedPreconditionException` (4506). `PreconditionFailedException`
  (4520) and `RestConfigurationException` (4570) already stood for one
  code each and stay final classes. A `catch` of any 1.x name keeps
  working.
- **One named constructor per rule.** `malformedContent($rule)` becomes
  `notJson()`, `tooDeep($limit)` and `notObjectOrArray()`;
  `invalidSetting($setting, $rule)` becomes seven constructors, one per
  setting rule, such as `mediaTypeOutOfGrammar()` and `jsonBodyLimits()`.
- **The status and the header fields stay with each failure.** Every class
  carries `$status` and `$headers`, which `RestException` declares, so
  `RestProblemMiddleware` answers each as before. The media types, the
  limits and the header field a rule names are typed data too
  (`$available`, `$accepted`, `$limit`, `$field`); the media types are the
  API's own and are quoted in the message, so a client still learns what
  the resource offers.

## Consequences

### Positive

- A handler reads the class, or catches an interface as before; each rule
  has one wording, written once in its class.
- The problem details of each failure are those of 1.0.0, with the media
  types quoted.

### Negative

- A major release: the named constructors change. The README's "Upgrading
  from 1.x" maps every 1.x named constructor.

## Alternatives Considered

- **Keep the three classes.** Rejected: §8.4 gives each code its class, and
  a constructor that takes its rule as text is the opposite of one rule.
- **A class per rule of 4570.** Rejected: §8.4 asks for a class per code;
  the rules of a code are its named constructors.

## References

- KaririCode Specification 4.8.1 §8.4; errata E-047, E-073 to E-076.
- ADR-005.

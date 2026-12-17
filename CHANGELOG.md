# Changelog

## 2.6.0 - 2026-12-17

**Added:** `msstc4php/vo-customs-doctrine` joins the domain Doctrine packages the bundle registers (type names
`customs_*`), suggested and switched off by `domain_types: false` like the others.

## 2.5.0 - 2026-12-09

**Added:** `msstc4php/vo-software-doctrine` joins the domain Doctrine packages the bundle registers (type names
`sw_*`), suggested and switched off by `domain_types: false` like the others.

## 2.4.0 - 2026-12-05

**Added:** `msstc4php/vo-einvoicing-doctrine` (type names `einv_*`), `msstc4php/vo-crypto-doctrine` (`crypto_*`) and
`msstc4php/vo-postal-doctrine` (`postal_*`) join the domain Doctrine packages the bundle registers, suggested and
switched off by `domain_types: false` like the others.

## 2.3.1 - 2026-12-01

**Security:** a value object's exception message no longer reaches API clients. `ValueObjectNormalizer` marked it
for the user, so `#[MapRequestPayload]` put it into the 422 violation's `hint` parameter, and the messages of the
vo-base core quote part of the rejected input (for example the e-mail address). The 422 keeps the property path and
Symfony's generic text; the message stays on the exception (`previous`) for logs.

## 2.3.0 - 2026-12-01

**Added:** `msstc4php/vo-organisations-doctrine` joins the domain Doctrine packages the bundle registers (type names
`org_*`), suggested and switched off by `domain_types: false` like the other four.

## 2.2.0 - 2026-11-24

**Added:** the Doctrine types of the domain packages. When the bundle registers the DBAL or ODM types, it also prepends
the types of every installed `msstc4php/vo-gs1-doctrine`, `msstc4php/vo-identifiers-doctrine`,
`msstc4php/vo-documents-doctrine` and `msstc4php/vo-finance-doctrine`, with the same checks as for
`msstc4php/vo-base-doctrine`: the registrar class and the Doctrine base type must both exist, so an ODM-only install
loads no ORM types. The packages are suggested, not required. Types of the same name in the application's own Doctrine
configuration still win; between the packages, vo-base-doctrine and then the earlier package keep a shared name (none
is shared today). The new option `domain_types` (default `true`) switches this off. Each installed package's DBAL types
are created on the first connection of every process (all four: about 300 types, about 5 ms and 1.6 MB on PHP 8.4
CLI); set `domain_types: false` and map the few you use if that matters.

**Changed:** the type map is no longer built when `orm`/`odm` is `false` or the Doctrine extension is absent.

## 2.1.0 - 2026-11-23

**Added:** the `codec_providers` option lists classes implementing vo-base's `Payload\ProvidesCodecs`; their codecs
join the mapper of the serializer normalizer and the route argument resolver. vo-documents' composite names need
`MSSTC4PHP\ValueObject\Documents\Codecs` there instead of 21 service definitions. An autoconfigured `PayloadCodec`
service still wins for the same class. A listed class that is not a `ProvidesCodecs` fails the container build, and so
does a list while both the `serializer` and the `value_resolver` groups are off (nothing would use the codecs).

**Changed:** requires `msstc4php/vo-base ^1.4` (was `^1.1`), the first release with `ProvidesCodecs` and the mapper's
support for abstract classes that resolve their concrete class (vo-documents' `MachineReadableZone`).

## 2.0.0 - 2026-11-22

**Deprecated:** `Framework\Validator\AssertCreditCardNumber`, following `Finance\CreditCardNumber` in
`msstc4php/vo-base` 1.3; use `new ValidValueObject(PaymentCardNumber::class)` with `PaymentCardNumber` from
`msstc4php/vo-finance`, and keep any custom message free of `{{ value }}`. There is no runtime deprecation notice.
Removal is no earlier than 3.0.

**Changed:** no constraint message quotes the rejected value any more. The default of `ValidValueObject` is "The value
is not a valid {{ type }}.", and every `Assert*` reads "The value is not a valid ..." ("The value is not a valid
IBAN.", "The value is not a valid e-mail address.", and so on). Violations reach API clients and logs, and a field may
hold anything typed into it: an IBAN, a phone number, a card number in the wrong field. The `{{ value }}` parameter is
still set, so a custom message can quote the value where that is wanted. Code or translations that matched the old
text need updating.
This covers constraint messages only: the `ValueObjectNormalizer` still passes the value object's own exception message
as the violation's `hint` parameter, and most vo-base exception messages quote a short excerpt of the input (`Iban`
and `CreditCardNumber` do not).

## 1.1.0 - 2026-11-11

**Changed:** the `{{ type }}` parameter of `ValidValueObject` (and every `Assert*`) is a lowercase label such as
"email address" instead of the class name, so violations sent to API clients name no internal class. Custom
messages using `{{ type }}` read differently.

**Added**

- `Framework\Serializer\ValueObjectNormalizer`: value objects in the Symfony Serializer, so DTOs behind
  `#[MapRequestPayload]` can use them; invalid input is a 422 with the property path. Registered when
  `symfony/serializer` is installed (`serializer` config node). `BoundedString` is excluded in both directions.
- `Framework\HttpKernel\ValueObjectValueResolver`: controller arguments typed with a string-, int- or float-backed
  value object resolve from route attributes; an invalid value is a 404 (`value_resolver` config node, on by
  default).
- Any `PayloadCodec` service is autoconfigured (`msstc4php_vo_base.payload_codec`) and reaches the normalizer and the
  resolver, so application composites work without wiring.
- Requires `msstc4php/vo-base` `^1.1` (the shared `Payload\ValueObjectMapper`); the Doctrine types need
  `msstc4php/vo-base-doctrine` `^1.1`.

## 1.0.0 - 2026-11-11

First stable release: from here on a breaking change needs 2.0. The bundle class, the `msstc4php_vo_base` config
alias and its options are part of that promise.

- Requires `msstc4php/vo-base` `^1.0`; the Doctrine types come from `msstc4php/vo-base-doctrine` `^1.0`. No code
  changes.

## 0.4.0 - 2026-11-09

**Changed (BC):** the package is renamed to the convention of third-party libraries with framework add-ons.

- Package `msstc4symfony/vo-base-bridge` is now `msstc4php/vo-base-bundle`; the GitHub repository moved to
  `msstc4php/vo-base-bundle`.
- Namespace `Msstc4Symfony\VoBaseBridge\` is now `MSSTC4PHP\ValueObject\Bundle\`.
- Bundle class `ValueObjectBridgeBundle` is now `Msstc4phpVoBaseBundle`; update `config/bundles.php`.
- Configuration alias `value_object_bridge` is now `msstc4php_vo_base`; rename `config/packages/value_object_bridge.yaml`
  and its root key.
- Requires `msstc4php/vo-base-doctrine` ^0.5 when installed (the renamed Doctrine bridge).
- Upgrading: replace the old packages and their VCS URLs with the new ones; `conflict` refuses to install an old
  package next to a new one.

## 0.3.0 - 2026-11-07

- Requires `msstc4php/vo-base` ^0.4 and, when installed, `msstc4php/vo-base-doctrine-bridge` ^0.4. The core
  validates more strictly (trailing newlines, spaces and control characters in URLs), so constraints reject such
  input now.

## 0.2.0 - 2026-11-07

- `AssertIpRange` constraint.
- Requires `msstc4php/vo-base` ^0.3 (0.1 and 0.2 are no longer accepted); the optional
  `msstc4php/vo-base-doctrine-bridge` must be ^0.3 as well.

## 0.1.1 - 2026-11-07

- Accepts `msstc4php/vo-base` and `msstc4php/vo-base-doctrine-bridge` 0.2 as well as 0.1.

## 0.1.0 - 2026-11-07

- Symfony Validator constraints for `msstc4php/vo-base` and `ValueObjectBridgeBundle`, which also registers the
  Doctrine types when `msstc4php/vo-base-doctrine-bridge` is installed.

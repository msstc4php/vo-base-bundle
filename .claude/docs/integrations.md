# Integrations

## The bundle

One line in `bundles.php`. Extension alias: `msstc4php_vo_base`.

```yaml
msstc4php_vo_base:
    orm: ~        # null auto-detects; false suppresses; true demands
    odm: ~
    domain_types: true  # adds the installed domain vo-*-doctrine types (since 1.3.0 / 2.2.0)
    validator: ~
    serializer: ~
    value_resolver: ~  # its dependency (symfony/http-kernel) is required, so null means on
```

Each group is independent:

| Value | Behaviour |
|---|---|
| `null` (default) | registers when both the dependency and the extension are present, stays quiet otherwise |
| `false` | never registers, even when everything is available |
| `true` | registers, or throws naming what is missing — the package or the extension |

`prependExtension()` writes into `doctrine.dbal.types` and `doctrine_mongodb.types`.
`loadExtension()` imports one `Resources/config/<group>.php` per enabled group: `ValidValueObjectValidator`
(`validator.constraint_validator`), `ValueObjectNormalizer` (`serializer.normalizer`, default priority, which is
ahead of `JsonSerializableNormalizer`), `ValueObjectValueResolver` (`controller.argument_value_resolver`, priority
105). Both of the latter share one private `Payload\ValueObjectMapper` service (`payload.php`, imported when either
group is on), which receives every service tagged `msstc4php_vo_base.payload_codec`
(`Msstc4phpVoBaseBundle::PAYLOAD_CODEC_TAG`); any `PayloadCodec` service is autoconfigured with it, so an
application's own composite value objects work in the Serializer without wiring.

Domain Doctrine types (1.3.0 / 2.2.0): `withDomainTypes()` adds `Gs1|Identifiers|Documents|Financial\Doctrine\{Orm,Odm}\TypeRegistrar::types()`
to the vo-base-doctrine map, each behind the same `class_exists(registrar) && class_exists(base Type)` gate, only when
the vo-base-doctrine map exists (the domain packages require it). One prepended block per extension; on a clash `+=`
keeps vo-base-doctrine, then the earlier registrar (there are none: prefixes `vo_`, `gs1_`, `id_`, `vod_`, `fin_`).
`domain_types` is read raw in `prependExtension()` like `orm`/`odm` (literal bool only). The app's own
`doctrine.dbal.types` / `doctrine_mongodb.types` entry of the same name wins (later config block), proven in
`OrmKernelTest`/`OdmKernelTest`. Tests fake an absent package by overriding `domainOrmRegistrars()` /
`domainOdmRegistrars()` with a non-existent FQCN (`BundleWithoutDomainPackages`).

Registered domain bridges, in map order: gs1 (`gs1_`), identifiers (`id_`), documents (`vod_`), finance (`fin_`),
organisations (`org_`, 1.4.0 / 2.3.0), einvoicing (`einv_`), crypto (`crypto_`), postal (`postal_`; 1.5.0 / 2.4.0),
software (`sw_`, 1.6.0 / 2.5.0), customs (`customs_`, 1.7.0 / 2.6.0). Adding one touches the two registrar lists, the
class doc and `domain_types` info(), README table and type count, composer suggest (+ composer-ci require-dev, sorted),
the `lowest-without-domain-packages` remove list, the unit lists, one ORM and one ODM kernel test, and the
`domain_types: false` assertion. ORM bridge tests check the `doctrine.dbal.connection_factory.types` parameter via
`assertTypeIsInTheMap()`, never `Type::getType()` alone (see known-issues).

Review fixes (2026-11-24 UTC): prependTypes() takes a closure and builds the map only when the flag is not `false` and
the extension exists (or `true` demands it, for the error reason): reading a map autoloads every type class. The base
types are seams too (`ormBase()`/`odmBase()`, `@internal` like all protected Doctrine seams);
`BundleWithOnlyOneDoctrineStack` proves each branch is gated by its own base. Cost of `domain_types: true` measured
2026-11-24 UTC on PHP 8.4.17 CLI (median of 15, `Type::addType` like DoctrineBundle's ConnectionFactory): 40 base types
1.4 ms / 0.36 MB, all 341 types 7.4 ms / 1.97 MB without opcache; 1.0 ms vs 6.0 ms with opcache file cache.
CI (main): `lowest-without-domain-packages` job in checks.yml (not a template file: verify-standard only requires the
`uses:` line) removes the four bridges and runs `--prefer-lowest`; simulated locally with local-git VCS repos: vo-base
1.1.0, vo-base-doctrine 1.1.0, 111 tests OK, 6 skipped. IntegrationKernel cache is now
`sys_get_temp_dir()/vo-base-bundle-kernel/<xxh3(project dir)>/<id>`, so main and the 2.x worktree no longer share
compiled containers (supersedes the "delete the directory" advice in known-issues.md).

ODM test gotcha: `Doctrine\ODM\MongoDB\Types\Type::overrideType()` does not drop the instance cache of `getType()`,
so within one PHPUnit process an override is visible only in `Type::getTypesMap()`; the override test restores the
package type afterwards.

The bundle never calls `TypeRegistrar::registerAll()`. Static registration
remains the route for bare Doctrine; mixing both in one process is unnecessary
and the `hasType` guard would survive it anyway.

## Symfony Validator

`ValidValueObject` plus 14 `Assert*` constraints, each naming one value object.
Validation runs the value object's own constructor and turns its exception into
a violation, so the rules live in one place rather than being restated as
constraint options.

## Serializer and route arguments

- `ValueObjectNormalizer` uses the core mapper both ways; `getSupportedTypes()` returns `[ValueObject::class => true]`,
  which the Serializer matches by subclass. Errors become `NotNormalizableValueException` with
  `useMessageForUser: true`, so `#[MapRequestPayload]` answers 422 with the value object's message and the
  `deserialization_path`.
- Input goes through the mapper's `fromUntrustedPayload()`. `supportsDenormalization()` claims every supported value
  object **including** trusted-source-only ones (`BoundedString`) and `denormalize()` refuses those: declining them
  is not safe, because `ObjectNormalizer` (priority -1000) would then build a `BoundedString` through its public
  constructor from the client's `{value, minLength, maxLength}`. Output declines them, so `BoundedString` keeps the
  `JsonSerializableNormalizer` form (bare string) and publishes no limits.
- Expected types in `NotNormalizableValueException` are the mapper's `payloadType()` (string/int/float/array), never
  the class: `RequestPayloadValueResolver` always renders "This value should be of type {{ type }}." from them and
  puts the exception message into a `hint` parameter (only when `useMessageForUser`). `useMessageForUser` is false
  for `InvalidPayloadException` (its message names classes), true for invalid content.
- `ValueObjectValueResolver`'s 404 message contains the class and the value object's message, as Symfony's
  `BackedEnumValueResolver` does. Production renders only the status text; apps that render exception messages show
  it.
- `ValueObjectValueResolver` reads route attributes only, like `BackedEnumValueResolver`, and leaves enums,
  composites, variadics and untyped arguments to others. Invalid → `NotFoundHttpException`.

## No class names in client-facing errors

Every path that reaches an API client avoids internal class names: the normalizer reports JSON types,
`ValidValueObject`'s `{{ type }}` is a label derived from the short class name ("email address"), the Laravel rule's
`:type` uses the same rule. Only the route resolver's 404 message names the class, and Symfony shows that text in debug
mode only.

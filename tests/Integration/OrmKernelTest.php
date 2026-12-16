<?php

declare(strict_types=1);

namespace MSSTC4PHP\ValueObject\Bundle\Test\Integration;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Type;
use MSSTC4PHP\ValueObject\Bundle\Framework\Validator\AssertEmailAddress;
use MSSTC4PHP\ValueObject\Bundle\Test\Integration\Fixture\ApplicationGtinType;
use MSSTC4PHP\ValueObject\Bundle\Test\Integration\Kernel\IntegrationKernel;
use MSSTC4PHP\ValueObject\Crypto\Doctrine\Orm\SolanaAddressType;
use MSSTC4PHP\ValueObject\Customs\Doctrine\Orm\EoriType;
use MSSTC4PHP\ValueObject\Doctrine\Orm\EmailAddressType;
use MSSTC4PHP\ValueObject\EInvoicing\Doctrine\Orm\ElectronicAddressType;
use MSSTC4PHP\ValueObject\Gs1\Doctrine\Orm\GtinType;
use MSSTC4PHP\ValueObject\Gs1\Key\Gtin;
use MSSTC4PHP\ValueObject\Identity\EmailAddress;
use MSSTC4PHP\ValueObject\Organisations\Doctrine\Orm\EuVatNumberType;
use MSSTC4PHP\ValueObject\Postal\Doctrine\Orm\PostalCodeType;
use MSSTC4PHP\ValueObject\Software\Doctrine\Orm\PackageUrlType;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Proves the bundle in a real container, not against stubs: prepending the type
 * map is one thing, DoctrineBundle actually accepting it is another.
 */
#[CoversNothing]
#[RequiresMethod(DoctrineBundle::class, 'build')]
final class OrmKernelTest extends TestCase
{
    // DBAL only: type registration goes through doctrine.dbal.types, and
    // enabling the ORM section would pull in the proxy factory, which is beside
    // the point here.
    private const array DBAL_CONFIG = [
        'dbal' => ['driver' => 'pdo_sqlite', 'url' => 'sqlite:///:memory:'],
    ];

    // A debug kernel registers ErrorHandler on boot; early Symfony 7.4 leaves it installed after shutdown.
    #[Override]
    protected function tearDown(): void
    {
        \restore_exception_handler();
    }

    public function testKernelBootsAndDoctrineKnowsTheTypes(): void
    {
        $kernel = new IntegrationKernel([new DoctrineBundle()], ['doctrine' => self::DBAL_CONFIG], 'orm');
        $kernel->boot();

        // DoctrineBundle hands the prepended map to the connection factory, so
        // the DBAL registry fills when a connection is built, not at boot.
        $this->connection($kernel);

        self::assertTrue(Type::hasType(EmailAddressType::NAME));
        self::assertInstanceOf(EmailAddressType::class, Type::getType(EmailAddressType::NAME));

        $kernel->shutdown();
    }

    #[RequiresMethod(GtinType::class, 'convertToPHPValue')]
    public function testDomainPackageTypesAreRegisteredToo(): void
    {
        $kernel = new IntegrationKernel([new DoctrineBundle()], ['doctrine' => self::DBAL_CONFIG], 'orm-domain');
        $kernel->boot();

        $platform = $this->connection($kernel)->getDatabasePlatform();
        $type = Type::getType(GtinType::NAME);
        self::assertInstanceOf(GtinType::class, $type);

        $gtin = Gtin::from('4006381333931');
        $back = $type->convertToPHPValue($type->convertToDatabaseValue($gtin, $platform), $platform);
        self::assertInstanceOf(Gtin::class, $back);
        self::assertTrue($gtin->equals($back));

        $kernel->shutdown();
    }

    #[RequiresMethod(GtinType::class, 'convertToPHPValue')]
    public function testTheApplicationsOwnTypeOfTheSameNameWins(): void
    {
        $config = self::DBAL_CONFIG;
        $config['dbal']['types'] = [GtinType::NAME => ApplicationGtinType::class];

        $kernel = new IntegrationKernel([new DoctrineBundle()], ['doctrine' => $config], 'orm-app-type');
        $kernel->boot();

        $registered = self::typeMap($kernel);
        self::assertSame(['class' => ApplicationGtinType::class], $registered[GtinType::NAME] ?? null);
        self::assertArrayHasKey(EmailAddressType::NAME, $registered);

        $kernel->shutdown();
    }

    #[RequiresMethod(EuVatNumberType::class, 'convertToPHPValue')]
    public function testOrganisationTypesAreRegisteredToo(): void
    {
        $kernel = new IntegrationKernel([new DoctrineBundle()], ['doctrine' => self::DBAL_CONFIG], 'orm-organisations');
        $kernel->boot();

        self::assertTypeIsInTheMap($kernel, EuVatNumberType::NAME, EuVatNumberType::class);

        $kernel->shutdown();
    }

    #[RequiresMethod(ElectronicAddressType::class, 'convertToPHPValue')]
    #[RequiresMethod(SolanaAddressType::class, 'convertToPHPValue')]
    #[RequiresMethod(PostalCodeType::class, 'convertToPHPValue')]
    public function testEInvoicingCryptoAndPostalTypesAreRegisteredToo(): void
    {
        $kernel = new IntegrationKernel([new DoctrineBundle()], ['doctrine' => self::DBAL_CONFIG], 'orm-three-bridges');
        $kernel->boot();

        self::assertTypeIsInTheMap($kernel, ElectronicAddressType::NAME, ElectronicAddressType::class);
        self::assertTypeIsInTheMap($kernel, SolanaAddressType::NAME, SolanaAddressType::class);
        self::assertTypeIsInTheMap($kernel, PostalCodeType::NAME, PostalCodeType::class);

        $kernel->shutdown();
    }

    #[RequiresMethod(PackageUrlType::class, 'convertToPHPValue')]
    public function testSoftwareTypesAreRegisteredToo(): void
    {
        $kernel = new IntegrationKernel([new DoctrineBundle()], ['doctrine' => self::DBAL_CONFIG], 'orm-software');
        $kernel->boot();

        self::assertTypeIsInTheMap($kernel, PackageUrlType::NAME, PackageUrlType::class);

        $kernel->shutdown();
    }

    #[RequiresMethod(EoriType::class, 'convertToPHPValue')]
    public function testCustomsTypesAreRegisteredToo(): void
    {
        $kernel = new IntegrationKernel([new DoctrineBundle()], ['doctrine' => self::DBAL_CONFIG], 'orm-customs');
        $kernel->boot();

        self::assertTypeIsInTheMap($kernel, EoriType::NAME, EoriType::class);

        $kernel->shutdown();
    }

    public function testDomainTypesSwitchedOffKeepTheBaseTypes(): void
    {
        $kernel = new IntegrationKernel(
            [new DoctrineBundle()],
            ['doctrine' => self::DBAL_CONFIG, 'msstc4php_vo_base' => ['domain_types' => false]],
            'orm-no-domain',
        );
        $kernel->boot();

        $registered = self::typeMap($kernel);
        self::assertArrayHasKey(EmailAddressType::NAME, $registered);
        self::assertArrayNotHasKey('gs1_gtin', $registered);
        self::assertArrayNotHasKey('org_eu_vat_number', $registered);
        self::assertArrayNotHasKey('einv_electronic_address', $registered);
        self::assertArrayNotHasKey('crypto_solana_address', $registered);
        self::assertArrayNotHasKey('postal_code', $registered);
        self::assertArrayNotHasKey('sw_package_url', $registered);
        self::assertArrayNotHasKey('customs_eori', $registered);

        $kernel->shutdown();
    }

    public function testConstraintValidatorIsWiredEndToEnd(): void
    {
        $kernel = new IntegrationKernel([new DoctrineBundle()], ['doctrine' => self::DBAL_CONFIG], 'orm-validator');
        $kernel->boot();

        $validator = $this->testContainer($kernel)->get(ValidatorInterface::class);
        self::assertInstanceOf(ValidatorInterface::class, $validator);

        self::assertCount(0, $validator->validate('user@example.com', new AssertEmailAddress()));
        self::assertGreaterThan(0, \count($validator->validate('not-an-email', new AssertEmailAddress())));

        $kernel->shutdown();
    }

    public function testExplicitFalseKeepsDoctrineWithoutTheTypes(): void
    {
        // A fresh type name that no other test registers, so the assertion is
        // about this kernel rather than about global registry leftovers.
        $kernel = new IntegrationKernel(
            [new DoctrineBundle()],
            ['doctrine' => self::DBAL_CONFIG, 'msstc4php_vo_base' => ['orm' => false]],
            'orm-disabled',
        );
        $kernel->boot();

        $registered = self::typeMap($kernel);
        self::assertArrayNotHasKey(EmailAddressType::NAME, $registered);

        $kernel->shutdown();
    }

    public function testValueObjectSurvivesTheRegisteredType(): void
    {
        $kernel = new IntegrationKernel([new DoctrineBundle()], ['doctrine' => self::DBAL_CONFIG], 'orm-roundtrip');
        $kernel->boot();

        $platform = $this->connection($kernel)->getDatabasePlatform();
        $type = Type::getType(EmailAddressType::NAME);

        $email = EmailAddress::from('user@example.com');
        $back = $type->convertToPHPValue($type->convertToDatabaseValue($email, $platform), $platform);

        self::assertInstanceOf(EmailAddress::class, $back);
        self::assertTrue($email->equals($back));

        $kernel->shutdown();
    }

    private function testContainer(IntegrationKernel $kernel): ContainerInterface
    {
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }

    /**
     * Reads the map DoctrineBundle hands to the connection factory, not the global DBAL registry: any earlier test that
     * built a connection has already filled that registry with every installed type.
     *
     * @param non-empty-string $name
     * @param class-string<Type> $class
     */
    private static function assertTypeIsInTheMap(IntegrationKernel $kernel, string $name, string $class): void
    {
        self::assertSame(['class' => $class], self::typeMap($kernel)[$name] ?? null);
    }

    /** @return array<array-key, mixed> */
    private static function typeMap(IntegrationKernel $kernel): array
    {
        $registered = $kernel->getContainer()->getParameter('doctrine.dbal.connection_factory.types');
        self::assertIsArray($registered);

        return $registered;
    }

    private function connection(IntegrationKernel $kernel): Connection
    {
        $connection = $this->testContainer($kernel)->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

<?php

declare(strict_types=1);

namespace oihana\commands\helpers
{
    /**
     * Shadows the global checkdnsrr() for code in the oihana\commands\helpers namespace: the
     * records each type answers come from the test, not from the network. Without a table set,
     * the real function answers.
     */
    function checkdnsrr( string $hostname , string $type = 'MX' ) :bool
    {
        $records = \tests\oihana\commands\helpers\DnsRecords::$types ;

        if( $records === null )
        {
            return \checkdnsrr( $hostname , $type ) ;
        }

        \tests\oihana\commands\helpers\DnsRecords::$asked[] = $type ;

        return in_array( $type , $records , true ) ;
    }
}

namespace tests\oihana\commands\helpers
{
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\Attributes\Test;
    use PHPUnit\Framework\TestCase;

    use function oihana\commands\helpers\domainExists;

    /**
     * The record types the shadowed checkdnsrr() answers yes to, and those it was asked.
     */
    final class DnsRecords
    {
        /** @var list<string> */
        public static array $asked = [] ;

        /** @var list<string>|null Null: the real function answers. */
        public static ?array $types = null ;
    }

    /**
     * domainExists() with the DNS answers set by the test.
     *
     * It asked the network for example.com, which has an A record: the four other types were never
     * asked, and the coverage of the helper depended on the machine being online.
     */
    final class DomainExistsHelperTest extends TestCase
    {
        protected function setUp() :void
        {
            DnsRecords::$asked = [] ;
            DnsRecords::$types = [] ;
        }

        protected function tearDown() :void
        {
            DnsRecords::$asked = [] ;
            DnsRecords::$types = null ;
        }

        #[Test]
        public function testInvalidDomainReturnsFalse(): void
        {
            $this->assertFalse( domainExists('invalid_domain'));
            $this->assertFalse( domainExists('')); // empty not URL-valid
            $this->assertFalse( domainExists('-.example.com')); // hyphen start invalid URL when prefixed with http://
            $this->assertSame( [] , DnsRecords::$asked , 'The DNS is not asked about a name that is not one.' ) ;
        }

        /**
         * @return array<string, array{string}>
         */
        public static function recordTypes() :array
        {
            return
            [
                'A'     => [ 'A'     ] ,
                'AAAA'  => [ 'AAAA'  ] ,
                'CNAME' => [ 'CNAME' ] ,
                'MX'    => [ 'MX'    ] ,
                'NS'    => [ 'NS'    ] ,
            ] ;
        }

        #[Test]
        #[DataProvider('recordTypes')]
        public function testOneRecordOfAnyTypeIsEnough( string $type ): void
        {
            DnsRecords::$types = [ $type ] ;

            $this->assertTrue( domainExists( 'example.com' ) ) ;
            $this->assertSame( $type , DnsRecords::$asked[ array_key_last( DnsRecords::$asked ) ] , 'It went on asking after a yes.' ) ;
        }

        #[Test]
        public function testNoRecordIsNoDomain(): void
        {
            $this->assertFalse( domainExists( 'example.com' ) ) ;
            $this->assertSame( [ 'A' , 'AAAA' , 'CNAME' , 'MX' , 'NS' ] , DnsRecords::$asked ) ;
        }
    }
}

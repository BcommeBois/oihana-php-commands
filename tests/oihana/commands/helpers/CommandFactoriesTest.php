<?php

declare(strict_types=1);

namespace tests\oihana\commands\helpers;

use LogicException;
use RuntimeException;

use DI\Container;

use oihana\commands\enums\ExitCode;

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\TestCase;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

use function oihana\commands\helpers\commandFactories;

/**
 * The directory of a console builds nothing: a command is built when it is run, alone. A command whose
 * construction fails — a database that does not answer — fails alone and ends on 1; every other one runs.
 */
#[CoversFunction( 'oihana\commands\helpers\commandFactories' )]
final class CommandFactoriesTest extends TestCase
{
    private const string BACKUP = 'app:backup' ;
    private const string BROKEN = 'app:broken' ;
    private const string PING   = 'app:ping'   ;

    /**
     * How many times each command was built.
     *
     * @var array<string, int>
     */
    private array $built = [] ;

    public function testTheDirectoryBuildsNoCommand() :void
    {
        $factories = commandFactories( $this->container() , [ self::PING , self::BROKEN , self::BACKUP ] ) ;

        $this->assertSame( [ self::PING , self::BROKEN , self::BACKUP ] , array_keys( $factories ) ) ;
        $this->assertSame( [] , $this->built ) ;
    }

    public function testEachFactoryBuildsItsCommand() :void
    {
        $factories = commandFactories( $this->container() , [ self::PING , self::BACKUP ] ) ;

        $this->assertSame( self::BACKUP , $factories[ self::BACKUP ]()->getName() ) ;
        $this->assertSame( [ self::BACKUP => 1 ] , $this->built ) ;
    }

    public function testANameTheContainerDoesNotKnowIsLeftOut() :void
    {
        $this->assertSame( [ self::PING ] , array_keys( commandFactories( $this->container() , [ 'app:unknown' , self::PING ] ) ) ) ;
    }

    public function testANameThatIsNotAStringIsLeftOut() :void
    {
        $this->assertSame( [ self::PING ] , array_keys( commandFactories( $this->container() , [ 42 , null , self::PING ] ) ) ) ;
    }

    public function testNoListGivesNoCommand() :void
    {
        $this->assertSame( [] , commandFactories( $this->container() , null ) ) ;
        $this->assertSame( [] , commandFactories( $this->container() , self::PING ) ) ;
        $this->assertSame( [] , commandFactories( $this->container() , [] ) ) ;
    }

    public function testADefinitionThatIsNotACommandFailsWhenItIsBuiltSayingWhichOne() :void
    {
        $factories = commandFactories( new Container( [ 'app:string' => 'not a command' ] ) , [ 'app:string' ] ) ;

        $this->expectException( LogicException::class ) ;
        $this->expectExceptionMessage( '"app:string"' ) ;

        $factories[ 'app:string' ]() ;
    }

    public function testTheConsoleBuildsOnlyTheCommandItRuns() :void
    {
        $application = $this->application() ;

        $this->assertSame( ExitCode::SUCCESS , $application->run( new ArrayInput( [ 'command' => self::PING ] ) , new BufferedOutput() ) ) ;
        $this->assertSame( [ self::PING => 1 ] , $this->built ) ;
    }

    public function testACommandThatCannotBeBuiltFailsAloneAndEndsOnOne() :void
    {
        $application = $this->application() ;
        $output      = new BufferedOutput() ;

        $this->assertSame( ExitCode::FAILURE , $application->run( new ArrayInput( [ 'command' => self::BROKEN ] ) , $output ) ) ;
        $this->assertStringContainsString( 'Connection refused' , $output->fetch() ) ;

        $this->assertSame( ExitCode::SUCCESS , $application->run( new ArrayInput( [ 'command' => self::PING ] ) , new BufferedOutput() ) ) ;
        $this->assertArrayNotHasKey( self::BACKUP , $this->built ) ;
    }

    /**
     * A console given the directory of the three commands, which neither exits nor throws.
     *
     * @return Application
     */
    private function application() :Application
    {
        $application = new Application() ;

        $application->setAutoExit( false ) ;
        $application->setCatchExceptions( true ) ;
        $application->setCommandLoader( new FactoryCommandLoader( commandFactories( $this->container() , [ self::PING , self::BROKEN , self::BACKUP ] ) ) ) ;

        return $application ;
    }

    /**
     * Three commands: two that build, and one whose construction fails as a database that does not answer.
     *
     * @return Container
     */
    private function container() :Container
    {
        return new Container
        ([
            self::PING   => fn() :Command => $this->command( self::PING   ) ,
            self::BACKUP => fn() :Command => $this->command( self::BACKUP ) ,
            self::BROKEN => function() :Command
            {
                $this->built[ self::BROKEN ] = ( $this->built[ self::BROKEN ] ?? 0 ) + 1 ;
                throw new RuntimeException( 'Connection refused' ) ;
            } ,
        ]) ;
    }

    /**
     * A command that does nothing and ends on 0, counted when it is built.
     *
     * @param string $name The name of the command.
     *
     * @return Command
     */
    private function command( string $name ) :Command
    {
        $this->built[ $name ] = ( $this->built[ $name ] ?? 0 ) + 1 ;

        return new Command( $name )->setCode( static fn() :int => ExitCode::SUCCESS ) ;
    }
}

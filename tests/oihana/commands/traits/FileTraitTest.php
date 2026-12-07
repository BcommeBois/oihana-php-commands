<?php

declare(strict_types=1);

namespace tests\oihana\commands\traits;

use oihana\commands\traits\FileTrait;
use oihana\files\exceptions\FileException;
use PHPUnit\Framework\TestCase;

use oihana\commands\enums\ExitCode;
use oihana\commands\options\CommandOptions;
use RuntimeException;

/**
 * Unit tests for FileTrait
 */
class FileTraitTest extends TestCase
{
    private $trait;

    protected function setUp(): void
    {
        $this->trait = new class
        {
            use FileTrait;

            public array $systemCalledWith = [];

            /** @var list<string> What verbose said. */
            public array $messages = [];

            public function info( string|\Stringable $message , array $context = [] ) :void
            {
                $this->messages[] = (string) $message ;
            }

            // On mock la méthode system
            public function system
            (
                null|array|string         $command ,
                null|array|string         $args     = null  ,
                null|array|CommandOptions $options  = null  ,
                bool                      $silent   = false ,
                bool                      $verbose  = false ,
                ?string                   $previous = null  ,
                ?string                   $post     = null  ,
                bool                      $sudo     = false ,
                bool                      $dryRun   = false ,
            ): int {
                $this->systemCalledWith[] = func_get_args();

                if ( str_contains( $command, 'fail' ) )
                {
                    return ExitCode::FAILURE;
                }

                return ExitCode::SUCCESS;
            }
        };
    }

    public function testDeleteFileDryRunReturnsSuccessWithoutCallingSystem()
    {
        $result = $this->trait->deleteFile
        (
            '/tmp/testfile.txt',
            null,
            false,
            false,
            false,
            true // dryRun
        );

        $this->assertSame(ExitCode::SUCCESS, $result);
        $this->assertCount(1, $this->trait->systemCalledWith);

        $calledArgs = $this->trait->systemCalledWith[0];

        $this->assertStringContainsString('rm -f', $calledArgs[0]);
        $this->assertTrue($calledArgs[8]); // dryRun param true
    }

    public function testDeleteFileThrowsWhenAssertableAndStatusNotSuccess()
    {
        $this->expectException( FileException::class ) ;
        $this->trait->deleteFile('/tmp/testfile.txt', null, false, true);
    }

    public function testDeleteFileThrowsRuntimeExceptionWhenAssertableAndSystemFails()
    {
        // A path containing 'fail' makes the fixture's system() mock return FAILURE;
        // the file is real so assertFile() passes and the post-system guard is reached.
        $path = tempnam( sys_get_temp_dir() , 'fail_' );

        try
        {
            $this->expectException( RuntimeException::class );
            $this->expectExceptionMessage( 'Failed to delete the file via exec command' );

            $this->trait->deleteFile( $path , null , false , true ); // assertable = true
        }
        finally
        {
            @unlink( $path );
        }
    }

    /**
     * `rm -f ''` deleted nothing and said it had, after a deprecation notice from escapeshellarg().
     */
    public function testDeleteFileRefusesAnEmptyOrNullPath()
    {
        foreach( [ null , '' ] as $path )
        {
            try
            {
                $this->trait->deleteFile( $path ) ;
            }
            catch( RuntimeException $exception )
            {
                $message = $exception->getMessage() ;
            }

            if( !isset( $message ) )
            {
                $this->fail( sprintf( 'deleteFile( %s ) went through.' , var_export( $path , true ) ) ) ;
            }

            $this->assertSame( 'Failed to delete an empty or null file path' , $message ) ;

            unset( $message ) ;
        }

        $this->assertSame( [] , $this->trait->systemCalledWith , 'No rm was asked for.' ) ;
    }

    public function testMakeFileThrowsWhenFilePathEmpty()
    {
        $this->expectException( RuntimeException::class ) ;
        $this->expectExceptionMessage('Failed to write an empty or null file path');
        $this->trait->makeFile(null);
    }

    public function testMakeFileCreatesDirectoryAndFileSuccessfully()
    {
        $result = $this->trait->makeFile
        (
            '/tmp/testdir/testfile.txt',
            'Hello World'
        );

        $this->assertSame(ExitCode::SUCCESS, $result);

        // Vérifie que mkdir et tee ont été appelés
        $commands = array_column($this->trait->systemCalledWith, 0);
        $this->assertStringContainsString('mkdir -p', $commands[0]);
        $this->assertStringContainsString('tee', $commands[1]);
    }

    /**
     * A configuration of three hundred lines printed whole hid the lines around it.
     */
    public function testMakeFileSaysOneLineAndNotTheContent()
    {
        $content = "server\n{\n    listen 80;\n}\n" ;

        $this->trait->makeFile( '/tmp/testdir/site.conf' , $content , verbose : true , sudo : true ) ;

        $this->assertSame( [ '[▶] write: /tmp/testdir/site.conf (4 line(s), with sudo)' . PHP_EOL ] , $this->trait->messages ) ;

        $tee = $this->trait->systemCalledWith[ 1 ] ;

        $this->assertSame( 'tee ' . escapeshellarg( '/tmp/testdir/site.conf' ) , $tee[ 0 ] ) ;
        $this->assertFalse( $tee[ 4 ] , 'system() would print the command, the content with it.' ) ;
        $this->assertStringContainsString( 'listen 80;' , $tee[ 5 ] , 'The content still goes to tee.' ) ;
    }

    public function testMakeFileCountsTheLastLineWithoutItsNewLine()
    {
        $this->trait->makeFile( '/tmp/testdir/a.txt' , "a\nb" , verbose : true ) ;
        $this->trait->makeFile( '/tmp/testdir/b.txt' , '' , verbose : true ) ;

        $this->assertSame
        (
            [
                '[▶] write: /tmp/testdir/a.txt (2 line(s))' . PHP_EOL ,
                '[▶] write: /tmp/testdir/b.txt (0 line(s))' . PHP_EOL ,
            ] ,
            $this->trait->messages
        ) ;
    }

    /**
     * As documented: a null content is an empty file. It stopped on a TypeError in
     * escapeForPrintf(), which takes a string only.
     */
    public function testMakeFileWritesAnEmptyFileForANullContent()
    {
        $result = $this->trait->makeFile( '/tmp/testdir/empty.txt' , null , verbose : true ) ;

        $this->assertSame( ExitCode::SUCCESS , $result ) ;
        $this->assertSame( "printf '%s' ''" , $this->trait->systemCalledWith[ 1 ][ 5 ] ) ;
        $this->assertSame( [ '[▶] write: /tmp/testdir/empty.txt (0 line(s))' . PHP_EOL ] , $this->trait->messages ) ;
    }

    public function testMakeFileSaysNothingWhenNotVerbose()
    {
        $this->trait->makeFile( '/tmp/testdir/site.conf' , 'server {}' ) ;

        $this->assertSame( [] , $this->trait->messages ) ;
    }

    /**
     * system() throws with the whole command in its message, the content with it: the file is
     * said instead, and the shell's code kept.
     */
    public function testMakeFileFailsWithoutTheContent()
    {
        $this->trait = new class
        {
            use FileTrait ;

            public function system
            (
                null|array|string         $command ,
                null|array|string         $args     = null  ,
                null|array|CommandOptions $options  = null  ,
                bool                      $silent   = false ,
                bool                      $verbose  = false ,
                ?string                   $previous = null  ,
                ?string                   $post     = null  ,
                bool                      $sudo     = false ,
                bool                      $dryRun   = false ,
            ): int
            {
                if( str_starts_with( $command , 'tee' ) )
                {
                    throw new RuntimeException( sprintf( 'The command %s | %s failed.' , $previous , $command ) , 4 ) ;
                }

                return ExitCode::SUCCESS ;
            }
        };

        try
        {
            $this->trait->makeFile( '/tmp/testdir/site.conf' , "server { listen 80; }\n" ) ;
        }
        catch( RuntimeException $exception )
        {
            $thrown = $exception ;
        }

        if( !isset( $thrown ) )
        {
            $this->fail( 'makeFile() went through a failed write.' ) ;
        }

        $this->assertSame( 'Failed to write the file: /tmp/testdir/site.conf' , $thrown->getMessage() ) ;
        $this->assertSame( 4 , $thrown->getCode() ) ;
        $this->assertNull( $thrown->getPrevious() , 'The previous exception carries the content.' ) ;
    }

    public function testMakeFileThrowsIfDirectoryCreationFails()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/Failed to create directory/');

        // On modifie la méthode system pour simuler échec mkdir
        $this->trait = new class {
            use FileTrait;
            public int $callCount = 0;
            public function system
            (
                null|array|string         $command ,
                null|array|string         $args     = null  ,
                null|array|CommandOptions $options  = null  ,
                bool                      $silent   = false ,
                bool                      $verbose  = false ,
                ?string                   $previous = null  ,
                ?string                   $post     = null  ,
                bool                      $sudo     = false ,
                bool                      $dryRun   = false ,
            ): int
            {
                $this->callCount++;
                if ($this->callCount === 1 && str_starts_with($command, 'mkdir'))
                {
                    return ExitCode::FAILURE ;
                }
                return ExitCode::SUCCESS;
            }
        };

        $this->trait->makeFile('/tmp/faildir/testfile.txt', 'content');
    }


    public function testMakeFileThrowsIfFileWriteFails()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/Failed to write the file/');

        $this->trait = new class
        {
            use FileTrait ;
            public int $callCount = 0;
            public function system
            (
                null|array|string         $command ,
                null|array|string         $args     = null  ,
                null|array|CommandOptions $options  = null  ,
                bool                      $silent   = false ,
                bool                      $verbose  = false ,
                ?string                   $previous = null  ,
                ?string                   $post     = null  ,
                bool                      $sudo     = false ,
                bool                      $dryRun   = false ,
            ): int {
                $this->callCount++ ;

                if ( $this->callCount === 1 && str_starts_with($command, 'mkdir') )
                {
                    return ExitCode::SUCCESS;
                }
                // tee fail
                if ( $this->callCount === 2 && str_starts_with($command, 'tee'))
                {
                    return ExitCode::FAILURE ;
                }
                return ExitCode::SUCCESS;
            }
        };

        $this->trait->makeFile('/tmp/dir/testfile.txt', 'content');
    }
}
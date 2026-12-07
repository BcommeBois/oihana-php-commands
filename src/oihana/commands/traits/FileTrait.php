<?php

namespace oihana\commands\traits;

use RuntimeException;

use oihana\commands\enums\ExitCode;
use oihana\commands\options\CommandOptions;
use oihana\files\exceptions\FileException;

use function oihana\commands\helpers\escapeForPrintf;
use function oihana\files\assertFile;

/**
 * Manages file system operations using shell commands.
 *
 * This trait encapsulates common file operations, such as creating and deleting files,
 * by executing underlying system commands (e.g., `rm`, `mkdir`, `tee`). It is designed
 * to be used in contexts where command-line interaction is preferred or necessary,
 * for instance, to handle complex permissions or to execute commands with elevated
 * privileges (`sudo`).
 *
 * It relies on the `CommandTrait` for command execution, thereby inheriting features
 * like `sudo` support, `dryRun` mode for testing, and verbosity control.
 *
 * @package oihana\commands\traits
 * @author  Marc Alcaraz (ekameleon)
 * @since   1.0.0
 *
 * @see CommandTrait
 */
trait FileTrait
{
    use CommandTrait ;

    /**
     * Deletes a file.
     *
     * @param string|null               $filePath    The absolute path to the file to delete; empty or null is refused.
     * @param null|array|CommandOptions $options     Optional command options, such as sudo or user context.
     * @param bool                      $verbose     Whether to output verbose logs.
     * @param bool                      $assertable  If true, asserts file existence and permissions before deletion.
     * @param bool                      $sudo        If true, the command is automatically prefixed with `sudo` to run with elevated privileges.
     * @param bool                      $dryRun      If true, simulates the execution without actually running the command. Always returns 0.
     *
     * @throws FileException It the file path is not valid or the file not exist.
     * @throws RuntimeException If the path is empty or null: `rm -f ''` deleted nothing and said it had.
     */
    public function deleteFile
    (
       ?string                    $filePath           ,
        null|array|CommandOptions $options    = null  ,
        bool                      $verbose    = false ,
        bool                      $assertable = false ,
        bool                      $sudo       = false ,
        bool                      $dryRun     = false ,
    )
    :int
    {
        if ( $assertable )
        {
            assertFile( $filePath ) ;
        }

        if( empty( $filePath ) )
        {
            throw new RuntimeException( 'Failed to delete an empty or null file path' ) ;
        }

        $status = $this->system
        (
            command : "rm -f " . escapeshellarg( $filePath ) ,
            options : $options ,
            silent  : true ,
            verbose : $verbose ,
            sudo    : $sudo ,
            dryRun  : $dryRun ,
        ) ;

        if ( $assertable && $status !== ExitCode::SUCCESS )
        {
            throw new RuntimeException("Failed to delete the file via exec command : $filePath" );
        }

        return ExitCode::SUCCESS ;
    }

    /**
     * Creates a file at the specified path with the given contents.
     * If the parent directory does not exist, it is created.
     *
     * The content goes to `tee` through `printf`, on the command line: neither the verbose output
     * nor a failure repeats it. With `$verbose`, one line says the file, its number of lines and
     * whether `sudo` writes it — a configuration of three hundred lines printed whole hid the lines
     * around it. A failure says the file and keeps the shell's code.
     *
     * @param string|null               $filePath The absolute path to the file to create.
     * @param string|null               $content  The content to write; if null, an empty file is created.
     * @param null|array|CommandOptions $options  Optional command options, such as sudo or user context.
     * @param bool                      $verbose  Whether to output verbose logs.
     * @param bool                      $sudo     If true, the command is automatically prefixed with `sudo` to run with elevated privileges.
     * @param bool                      $dryRun   If true, simulates the execution without actually running the command. Always returns 0.
     *
     * @return int `ExitCode::SUCCESS` (0) if the file creation succeeds.
     *
     * @throws RuntimeException If the directory or file cannot be created; the file's, with the
     *                          shell's code, without the content.
     * @example
     * ```php
     * $this->createFile
     * (
     *     '/var/www/html/robots.txt',
     *     'User-agent: *' . PHP_EOL . 'Disallow: /private/'
     * );
     * ```
     *
     */
    public function makeFile
    (
        ?string                   $filePath ,
        ?string                   $content  = '' ,
        null|array|CommandOptions $options  = null  ,
        bool                      $verbose  = false ,
        bool                      $sudo     = false ,
        bool                      $dryRun   = false ,
    )
    : int
    {
        if( empty( $filePath ) )
        {
            throw new RuntimeException("Failed to write an empty or null file path" ) ;
        }

        $dir = dirname( $filePath ) ;
        if ( !is_dir( $dir ) )
        {
            $status = $this->system
            (
                command  : "mkdir -p " . escapeshellarg( $dir ) ,
                options  : $options ,
                silent   : true ,
                verbose  : $verbose ,
                sudo     : $sudo ,
                dryRun   : $dryRun
            ) ;

            if ( $status !== ExitCode::SUCCESS )
            {
                throw new RuntimeException("Failed to create directory $dir" ) ;
            }
        }

        // null is an empty file, as documented: escapeForPrintf() takes a string only.

        $escapedContent  = escapeForPrintf ( $content ?? '' ) ;
        $filePathEscaped = escapeshellarg  ( $filePath ) ;

        if( $verbose )
        {
            $text  = (string) $content ;
            $lines = substr_count( $text , "\n" ) + ( $text !== '' && !str_ends_with( $text , "\n" ) ? 1 : 0 ) ;

            $this->info( sprintf( '[▶] write: %s (%d line(s)%s)' , $filePath , $lines , $sudo ? ', with sudo' : '' ) . PHP_EOL ) ;
        }

        // Not verbose, and its failure not passed on: both would carry the whole content.

        try
        {
            $status = $this->system
            (
                command  : "tee $filePathEscaped" ,
                options  : $options ,
                silent   : true ,
                verbose  : false ,
                previous : "printf '%s' $escapedContent" ,
                sudo     : $sudo ,
                dryRun   : $dryRun
            ) ;
        }
        catch( RuntimeException $exception )
        {
            throw new RuntimeException( "Failed to write the file: $filePath" , $exception->getCode() ) ;
        }

        if ( $status !== ExitCode::SUCCESS )
        {
            throw new RuntimeException("Failed to write the file: $filePath" ) ;
        }

        return ExitCode::SUCCESS;
    }
}
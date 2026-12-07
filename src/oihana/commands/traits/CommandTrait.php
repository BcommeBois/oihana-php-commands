<?php

namespace oihana\commands\traits;

use oihana\commands\enums\CommandParam;
use RuntimeException;

use oihana\commands\enums\ExitCode;
use oihana\commands\options\SudoCommandOptions;
use oihana\commands\options\CommandOptions;
use oihana\commands\Process;

use function oihana\commands\helpers\makeCommand;
use function oihana\commands\helpers\runProcess;
use function oihana\commands\helpers\silent;

/**
 *
 * @package oihana\commands\traits
 * @author  Marc Alcaraz (ekameleon)
 * @since   1.0.0
 */
trait CommandTrait
{
    /**
     * The global command options.
     * @var ?CommandOptions
     */
    public ?CommandOptions $commandOptions = null ;

    /**
     * Initialize the global command options.
     * @param array $init
     * @return static
     */
    protected function initializeCommandOptions( array $init = [] ) :static
    {
        $this->commandOptions = CommandOptions::create( $init[ CommandParam::COMMAND ] ?? $init ) ;
        return $this ;
    }

    /**
     * Executes a shell command with optional sudo/user context and silent mode and returns the output of the command.
     *
     * @param null|array|string   $command  The base shell command to execute (e.g. "wp plugin install").
     * @param null|array|string   $args     Optional additional arguments appended to the command, a string or an array of arguments.
     * @param CommandOptions|null $options  Whether to prefix the command with `sudo`. Defaults to `$this->sudo`.
     * @param bool                $silent   Whether to suppress the command's output.
     * @param bool                $verbose  Verbose the error message.
     * @param ?string             $previous The previous command to append.
     * @param ?string             $post     The post command to append at the end.
     * @param bool $sudo If true, the command is automatically prefixed with `sudo` to run with elevated privileges.
     * @param bool $dryRun If true, the command is not run: it is said when `$verbose`, and an empty string is returned.
     *
     * @return string The output of the command, trimmed; an empty string in a dry run.
     *
     * @throws RuntimeException If the command could not be run, or returned no output. Without
     *                          `$verbose`, the message names the command alone, as `makeCommand()`
     *                          joins it, without its options, arguments or pipes.
     *
     * @example
     * ```php
     * $this->system('wp theme install hello-elementor', '--path=/var/www/site' );
     * $this->system('ls', '-la', new CommandOptions([ 'sudo' => true, 'user' => 'www-data');
     * ```
     */
    public function exec
    (
        null|array|string $command ,
        null|array|string $args     = null  ,
        ?CommandOptions   $options  = null  ,
        bool              $silent   = false ,
        bool              $verbose  = false ,
        ?string           $previous = null  ,
        ?string           $post     = null  ,
        bool              $sudo     = false ,
        bool              $dryRun   = false ,

    )
    :string
    {
        $options     = $sudo ? new SudoCommandOptions() : CommandOptions::resolve( $this->commandOptions , $options ) ;
        $fullCommand = makeCommand( $command , $args , $options , $previous , $post ) ;

        if( $verbose )
        {
            $this->info( '[▶] exec: ' . $fullCommand  . PHP_EOL ) ;
        }

        if( $dryRun )
        {
            return '' ;
        }

        if ( $silent )
        {
            $fullCommand .= ' 2>&1'; // Capture aussi stderr dans stdout
        }

        $output = shell_exec( $fullCommand );

        // The command alone when not verbose, joined as makeCommand() joins it: an array printed
        // "Array". The whole line only when verbose, as it may carry what the options hold.

        $shown = $verbose ? $fullCommand : makeCommand( $command ) ;

        // false: the pipe to the shell could not be opened, and nothing ran.

        if( $output === false )
        {
            throw new RuntimeException( sprintf( 'The command `%s` could not be run.' , $shown ) ) ;
        }

        if( $output === null )
        {
            throw new RuntimeException( sprintf( 'The command `%s` returned no output.' , $shown ) ) ;
        }

        return trim( $output ) ;
    }

    /**
     * Executes a shell command using proc_open, capturing stdout, stderr, and the exit status.
     *
     * This method builds a full command from the base command, optional arguments, and optional sudo/user context.
     * It provides full control over the execution environment and captures both standard output and error output separately.
     *
     * The process runs through {@see runProcess()}: both outputs are read at the same time, so a
     * command with a lot to say on its error output cannot block, and an optional time limit
     * stops the command and everything it started.
     *
     * @param null|array|string   $command   The base shell command to execute (e.g. "wp plugin list").
     * @param null|array|string   $args      Optional arguments to pass to the command. Can be a string or array.
     * @param CommandOptions|null $options   Optional command options, such as sudo or user context.
     * @param bool                $verbose   Whether to display the full command before execution.
     * @param ?string             $previous  The previous command to append.
     * @param ?string             $post      The post command to append at the end.
     * @param bool                $sudo      If true, the command is automatically prefixed with `sudo` to run with elevated privileges.
     * @param bool                $dryRun    If true, simulates the execution without actually running the command. Always returns 0.
     * @param ?float              $timeout   The time limit, in seconds; null for none. Once it runs out, the command and its
     *                                       descendants are stopped, and the result says `timedOut`, with the status 124.
     *
     * @return Process
     *
     * @throws RuntimeException If the process could not be started.
     *
     * @example
     * ```php
     * $result = $this->proc( 'wp post list' , ' --format=ids') ;
     * if ( $result->status === 0 )
     * {
     *     $ids = explode( PHP_EOL , $result->output ) ;
     * }
     * ```
     */
    public function proc
    (
        null|array|string $command ,
        null|array|string $args     = null  ,
        ?CommandOptions   $options  = null  ,
        bool              $verbose  = false ,
        ?string           $previous = null  ,
        ?string           $post     = null  ,
        bool              $sudo     = false ,
        bool              $dryRun   = false ,
        ?float            $timeout  = null  ,
    )
    :Process
    {
        $options = $sudo ? new SudoCommandOptions() : CommandOptions::resolve( $this->commandOptions , $options ) ;

        $fullCommand = makeCommand( $command , $args , $options , $previous , $post ) ;

        if ( $verbose )
        {
            $this->info('[▶] proc: ' . $fullCommand . PHP_EOL ) ;
        }

        if( $dryRun )
        {
            return new Process
            ([
                Process::OUTPUT => "<do nothing>" ,
                Process::ERROR  => "" ,
                Process::STATUS => ExitCode::SUCCESS
            ]) ;
        }

        $process = runProcess( $fullCommand , $timeout ) ;

        $process->output = trim( (string) $process->output ) ;
        $process->error  = trim( (string) $process->error  ) ;

        return $process ;
    }

    /**
     * Executes a shell command with optional sudo/user context and silent mode.
     *
     * This method builds and executes a shell command string, optionally prefixed with `sudo -u <user>`.
     * It can suppress output using the `makeSilent()` method and throws an exception on failure.
     *
     * @param null|array|string         $command     The base shell command to execute (e.g. "wp plugin install").
     * @param null|array|string         $args        Optional additional arguments appended to the command, a string or an array of arguments.
     * @param null|array|CommandOptions $options     Whether to prefix the command with `sudo`. Defaults to `$this->sudo`.
     * @param bool                      $silent      Whether to suppress the command's output.
     * @param bool                      $verbose     Verbose the error message.
     * @param ?string                   $previous    Optional command to prepend (e.g., `cd /path &&`).
     * @param ?string                   $post        Optional command to append after execution (e.g., `; echo done`).
     * @param bool                      $sudo        If true, the command is automatically prefixed with `sudo` to run with elevated privileges.
     * @param bool                      $dryRun      If true, simulates the execution without actually running the command. Always returns 0.
     *
     * @return int The result code of the command (0 if successful).
     *
     * @throws RuntimeException RuntimeException If the command fails and `$dryRun` is false.
     *
     * @example
     * ```php
     * $this->system('wp theme install hello-elementor', '--path=/var/www/site' );
     * $this->system('ls', '-la', new CommandOptions([ 'sudo' => true, 'user' => 'www-data');
     * $this->system('rm -rf /tmp/sandbox', verbose:true, dryRun: true); // dry-run, shows command
     * ```
     */
    public function system
    (
        null|array|string         $command ,
        null|array|string         $args     = null  ,
        null|array|CommandOptions $options  = null  ,
        bool                      $silent   = false ,
        bool                      $verbose  = false ,
       ?string                    $previous = null  ,
       ?string                    $post     = null  ,
        bool                      $sudo     = false ,
        bool                      $dryRun   = false ,
    )
    : int
    {
        $options = $sudo ? new SudoCommandOptions() : CommandOptions::resolve( $this->commandOptions , $options ) ;

        $fullCommand = makeCommand( $command , $args , $options , $previous , $post ) ;

        if( $verbose )
        {
            $this->info( sprintf( '[▶] system: %s' , $fullCommand ) . PHP_EOL ) ;
        }

        if( $dryRun )
        {
            return ExitCode::SUCCESS ;
        }

        system( silent( $fullCommand , $silent ) , $status ) ;

        if( $status == ExitCode::SUCCESS )
        {
            return $status ;
        }
        else
        {
            throw new RuntimeException
            (
                sprintf( 'The command %s failed.' , $fullCommand ) ,
                $status
            ) ;
        }
    }
}
<?php

namespace oihana\commands\helpers;

use LogicException;

use Psr\Container\ContainerInterface;

use Symfony\Component\Console\Command\Command;

/**
 * The directory of a console: the name of each command, and the function that builds it — nothing is built here.
 *
 * Given to a Symfony `Application` through a `FactoryCommandLoader`, it lets the console build only the command that is
 * run. A command whose construction fails — a database that does not answer, for a command that opens a connection
 * when it is built — then fails alone, inside `Application::run()`, which shows the error and ends on 1; every other
 * command still runs. Building them all at boot would make that one failure stop the whole console.
 *
 * The key of each command in the container must be its name: the console looks a command up by its name, and Symfony
 * refuses a command built under another one. A name the container does not know is left out, as is a name that is not
 * a string. A definition that does not give a console command fails when it is built, saying which one.
 *
 * @param ContainerInterface $container The container holding the definitions of the commands.
 * @param mixed              $names     The names of the commands to offer, in their order.
 *
 * @return array<string, callable():Command> The function building each command, by name.
 *
 * @example
 * ```php
 * use Symfony\Component\Console\Application;
 * use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
 *
 * use function oihana\commands\helpers\commandFactories;
 *
 * $application = new Application() ;
 * $application->setCommandLoader( new FactoryCommandLoader( commandFactories( $container , [ 'app:backup' , 'app:heartbeat' ] ) ) ) ;
 * $application->run() ; // `console.php app:heartbeat` builds app:heartbeat, and nothing else
 * ```
 *
 * @package oihana\commands\helpers
 * @author  Marc Alcaraz (ekameleon)
 * @since   1.1.0
 */
function commandFactories( ContainerInterface $container , mixed $names ) :array
{
    if( !is_array( $names ) )
    {
        return [] ;
    }

    $factories = [] ;

    foreach( $names as $name )
    {
        if( !is_string( $name ) || !$container->has( $name ) )
        {
            continue ;
        }

        $factories[ $name ] = static function() use ( $container , $name ) :Command
        {
            $command = $container->get( $name ) ;

            if( !$command instanceof Command )
            {
                throw new LogicException( sprintf( 'The definition "%s" does not give a console command.' , $name ) ) ;
            }

            return $command ;
        } ;
    }

    return $factories ;
}

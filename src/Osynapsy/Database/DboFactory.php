<?php

/*
 * This file is part of the Osynapsy package.
 *
 * (c) Pietro Celeste <p.celeste@osynapsy.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Osynapsy\Database;

use Osynapsy\Database\DboInterface;

/**
 * This class build db connection and store it in connectionPool repo.
 *
 * @author Pietro Celeste <p.celeste@osynapsy.net>
 */
class DboFactory
{
    private $connectionPool = [];
    private $connectionIndex = [];
    private static $drivers = [];

    public function __construct()
    {
        self::registerDriver('mysql', Driver\Pdo\Connection::class);
        self::registerDriver('sqlite', Driver\Pdo\Connection::class);
    }

    /**
     * get a db connection and return
     *
     * @param idx $key
     *
     * @return object
     */
    public function getConnection($key) : ?DboInterface
    {
        return array_key_exists($key, $this->connectionPool) ? $this->connectionPool[$key] : null;
    }

    /**
     * Execute a db connection and return it
     *
     * @param string $connectionString contains parameter to access db (ex.: mysql:database:host:username:password:port)
     * @param mixed $idx
     * @return InterfaceDbo object
     */
    public function createConnection($connectionString, $idx = null) : DboInterface
    {
        if (array_key_exists($connectionString, $this->connectionIndex)) {
            return $this->connectionPool[$this->connectionIndex[$connectionString]];
        }
        $connectionParams = $this->buildConnectionParameters($connectionString);
        $connectionHandle = $this->buildConnection($connectionParams); 
        $databaseObject =  new Dbo($connectionHandle);
        $currentIndex = $idx ?? count($this->connectionPool);
        $this->connectionIndex[$connectionString] = $currentIndex;
        $this->connectionPool[$currentIndex] = $databaseObject;
        return $databaseObject;
    }
    
    protected function buildConnectionParameters($connectionString)
    {
        $connectionParameters = explode(':', $connectionString);
        if (empty($connectionParameters) || count($connectionParameters) < 2) {
            throw new \Exception('Connection parameters is invalid');
        }
        return $connectionParameters;
    }
    
    protected function buildConnection($connectionParameters)
    {        
        $connectionClass = self::$drivers[$connectionParameters[0]] ?? null;
        if (empty($connectionClass)) {
            throw new \Exception(sprintf("Db driver %s do not exists", $connectionParameters[0]));            
        }        
        return new $connectionClass($connectionParameters);
    }

    public static function registerDriver(string $name, string $connectionClass)
    {
        self::$drivers[$name] = $connectionClass;        
    }

    public static function getDrivers(string $name)
    {
        return self::$drivers;
    }
}

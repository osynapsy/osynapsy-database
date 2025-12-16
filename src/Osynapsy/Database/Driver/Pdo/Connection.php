<?php
namespace Osynapsy\Database\Driver\Pdo;

/**
 * Description of Connect
 *
 * @author peter
 */
class Connection extends \PDO
{
    const DBO_FETCH_NUM = \PDO::FETCH_NUM;
    const DBO_FETCH_ASSOC = \PDO::FETCH_ASSOC;
    const DBO_FETCH_COLUMN = \PDO::FETCH_COLUMN;
    const DBO_FETCH_KEY_PAIR = \PDO::FETCH_KEY_PAIR;
    
    private $connectionStringDecoder = [
        'sqlite' => [
            'dbname'
        ],
        '*' => [
            'host',
            'dbname',
            'username',
            'password',
            'port'
        ]
    ];

    private $param = [
        'queryParameterDummy' => '?',
        'backticks' => '"'
    ];

    public function __construct($cnParameters)
    {        
        $pdoConnectionString = $this->buildConnectionString($cnParameters);
        $pdoConnectionOptions = $this->buildConnectionOptions($this->type);
        parent::__construct($pdoConnectionString, $this->username, $this->password, $pdoConnectionOptions);
        $this->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    }

    private function buildConnectionString($cnParameters)
    {
        $this->type = array_shift($cnParameters);
        $rawDecoder = $this->connectionStringDecoder[$this->type] ?? $this->connectionStringDecoder['*'];
        $decoderLen = min(count($rawDecoder), count($cnParameters));
        $decoder = array_chunk($rawDecoder, $decoderLen)[0];
        $pdoConnectionArray = [];
        foreach(array_combine($decoder, $cnParameters) as $pid => $pval) {
            if (!in_array($pid,['username', 'password'])) {
                $pdoConnectionArray[] = "$pid=$pval";
            }
            $this->{$pid} = $pval;
        }
        return sprintf('%s:%s;', $this->type, implode(';', $pdoConnectionArray));
    }

    protected function buildConnectionOptions($type)
    {
        $options = [];
        switch ($type) {
            case 'mysql' :
                $options[\PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES utf8mb4";
                $this->backticks = '`';
                break;
        }
        return $options;
    }
    
    public function prepare($sql, array $options = [])
    {
        return new Statement(parent::prepare($sql,$options));
    }

    public function begin()
    {
        $this->beginTransaction();
    }

    public function __get($key)
    {
        return array_key_exists($key, $this->param) ? $this->param[$key] : null;
    }

    public function __set($key, $value)
    {
        return $this->param[$key] = $value;
    }
    
    public function __call(string $name, array $arguments): mixed {
        return call_user_func_array([\PDO, $name], $arguments);
    }
}

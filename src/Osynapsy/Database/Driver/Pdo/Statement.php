<?php
namespace Osynapsy\Database\Driver\Pdo;

/**
 * Description of Statement
 *
 * @author Pietro Celeste <p.celeste@osynapsy.net>
 */
class Statement
{   
    private $statement;

    public function __construct(\PDOStatement $statement)
    {
        $this->statement = $statement;
    }

    public function execute(array $parameters = [])
    {
        return $this->statement->execute($parameters);
    }

    protected function get()
    {
        return $this->statement;
    }

    public function fetch()
    {
        return $this->statement->fetch(Connection::DBO_FETCH_NUM);
    }

    public function fetchAssoc()
    {
        return $this->statement->fetch(Connection::DBO_FETCH_ASSOC);
    }

    public function fetchAll($pdoFetchMethod = Connection::DBO_FETCH_ASSOC)
    {
        return $this->statement->fetchAll($pdoFetchMethod);
    }

    public function fetchAllAssoc()
    {
        return $this->statement->fetchAll(Connection::DBO_FETCH_ASSOC);
    }

    public function fetchColumn($fetchColumnIdx)
    {
        return $this->statement->fetchAll(Connection::DBO_FETCH_NUM, $fetchColumnIdx);
    }

    public function getColumns()
    {
        $cols = [];
        $ncol = $this->statement->columnCount();
        for ($i = 0; $i < $ncol; $i++) {
            $cols[] = $this->statement->getColumnMeta($i);
        }
        return $cols;
    }
    
    protected function raiseException($object, array $errorkeys = ['message'], $postfix = null)
    {
        $err = oci_error($object);  // For oci_parse errors pass the connection handle
        $errorMessage = [];
        foreach($errorkeys as $errorkey) {
            $errorMessage[] = $err[$errorkey];
        }
        if (!empty($postfix)) {
            $errorMessage[] = $postfix;
        }
        throw new \Exception(implode(PHP_EOL, $errorMessage));
    }

    public function __invoke()
    {
        return $this->statement;
    }

    public function __call(string $name, array $arguments): mixed
    {
        return call_user_func_array([$this->statement, $name], $arguments);
    }
}

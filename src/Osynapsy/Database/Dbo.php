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

use Osynapsy\Database\Driver\DboInterface;
use Osynapsy\Database\Sql\Select;
use Osynapsy\Sql\Update;
use Osynapsy\Sql\Delete;
use Osynapsy\Sql\Insert;

/**
 * Pdo wrap class
 *
 * @author   Pietro Celeste <p.celeste@osynapsy.net>
 */
class Dbo implements DboInterface
{
    private $statement;
    private $connection;

    public function __construct($databaseConnection)
    {
        $this->connection = $databaseConnection;
    }

    public function begin()
    {
        $this->connection->beginTransaction();
    }

    public function countColumn()
    {
       return $this->statement->columnCount();
    }

    public function createTemporaryTable($table, array $columns, array $dataset = [])
    {
        $fields = implode(',', array_map(function($value){return "$value VARCHAR(255)";}, $columns));
        $this->execCommand(sprintf("CREATE TEMPORARY TABLE %s (%s)", $table, $fields));
        if (!empty($dataset)) {
            $this->multiInsert($table, array_values($dataset));
        }
    }

    public function getStatement()
    {
        return $this->statement;
    }

    public function getType()
    {
        return $this->connection->type;
    }

    //Prendo l'ultimo valore di un campo autoincrement dopo l'inserimento
    public function lastId()
    {
        return $this->connection->lastInsertId();
    }

    public function execute($command, array $parameters = [])
    {
        if (empty($parameters)) {
            return $this->connection::exec($command);
        }
        $statement = $this->connection->prepare($command);
        return $statement->execute($parameters);
    }

    public function multiExecute($command, $values)
    {
        $this->connection->beginTransaction();
        $statement = $this->connection->prepare($command);
        foreach ($values as $rec) {
            try {
                $statement->execute($rec);
            } catch (\Exception $e){
                $this->connection->rollBack();
                $this->raiseException($e->getMessage(), $command, $rec);
            }
        }
        $this->connection->commit();
    }

    protected function query($sql, array $parameters = [])
    {
        try {
            $this->statement = $this->connection->prepare($sql);
            $this->statement->execute($parameters);
            return $this->statement;
        } catch(\Exception $e) {
            $this->raiseException($e, $sql, $parameters);
        }
    }

    public function find($sql, array $parameters = [], $fetchMethod = null)
    {
        $statement = $this->query($sql, $parameters);
        return $statement->fetchAll($fetchMethod ?? $this->connection::DBO_FETCH_NUM);
    }

    public function findAssoc($sql, array $parameters = [])
    {
        return $this->find($sql, $parameters, $this->connection::DBO_FETCH_ASSOC);
    }

    public function findOne($sql, array $parameters = [])
    {
        return $this->first($sql, $parameters, $this->connection::DBO_FETCH_NUM);
    }

    public function findOneAssoc($sql, array $parameters = [])
    {
        return $this->first($sql, $parameters, $this->connection::DBO_FETCH_ASSOC);
    }

    public function findColumn($sql, array $parameters = [], $columnIdx = 0)
    {
        $statement = $this->query($sql, $parameters);
        return $statement->fetchColumn($columnIdx);
    }

    public function findKeyPair($sql, array $parameters = [])
    {
        return $this->find($sql, $parameters, $this->connection::DBO_FETCH_KEY_PAIR);
    }

   /**
    * Executes a query and returns the first result.
    *
    * - If the query returns multiple columns, an associative array is returned.
    * - If the query returns a single column, the scalar value is returned.
    * - If no rows are found, null is returned.
    *
    * @param string $sql     SQL query
    * @param array  $params  Named parameters for binding
    * @return mixed|null     First row or first scalar value, or null if no results
    */
    public function first($sql, array $parameters = [], $fetchMethod = null)
    {
        $raw = $this->find($sql, $parameters, $fetchMethod ?? $this->connection::DBO_FETCH_NUM);
        if (empty($raw)) {
            return null;
        }
        $one = array_shift($raw);
        return is_array($one) && count($one) == 1 ? array_values($one)[0] : $one;
    }

    public function insert($table, array $binds)
    {
        $cmdHandle = new Insert($table, $binds);
        $this->execute(strval($cmdHandle), $cmdHandle->getBinds());
        return $this->lastId();
    }

    public function multiInsert(string $table, array $rows)
    {
        if (empty($rows) || !is_array($rows[0])) {
            return null;
        }
        $lastId = null;
        foreach ($rows as $row) {
            $sql = new \Osynapsy\Database\Sql\Insert($table, $row);
            $this->execute(strval($sql), $sql->getBinds());
            $lastId = $this->lastId();
        }
        return $lastId;
    }


    public function update($table, array $binds, array $conditions)
    {
        $cmdHandle = new Update($table, $binds, $conditions);
        return $this->execute(strval($cmdHandle), $cmdHandle->getBinds());
    }

    public function delete($table, array $conditions)
    {
        $cmdHandle = new Delete($table, $conditions);
        $this->execute(strval($cmdHandle), $cmdHandle->getBinds());
    }

    public function replace($table, $binds, $conditions)
    {
        if ($this->selectOne($table, $conditions, ['count(*)'], $this->connection::DBO_FETCH_NUM)) {
            $this->update($table, $binds, $conditions);
            return;
        }
        $this->insert($table, array_merge($binds, $conditions));
    }

    public function replaceRet($table, $args, $conditions, $fieldToReturn = null)
    {
        $result = $this->selectOne($table, $conditions, [$fieldToReturn ?? 'count(*)'],  $this->connection::DBO_FETCH_NUM);
        if (!empty($result)) {
            $this->update($table, $args, $conditions);
            return $result;
        }
        return $this->insert($table, array_merge($args, $conditions));
    }

    public function select($table, array $conditions, array $fields = ['*'], array $orderBy = [], int $fetchMethod = null)
    {
        list($sql, $params) = $this->selectBuild($table, $fields, $conditions, $orderBy);
        return $this->find($sql, $params, $fetchMethod ?? $this->connection::DBO_FETCH_ASSOC);
    }

    public function selectOne($table, array $conditions, array $fields = ['*'], int $fetchMethod = null)
    {
        list($sql, $params) = $this->selectBuild($table, $fields, $conditions, []);
        return $this->first($sql, $params, $fetchMethod ?? $this->connection::DBO_FETCH_ASSOC);
    }

    private function selectBuild($table, array $fields, array $conditions, array $orderBy)
    {
        $sql = ['SELECT '. implode(',', $fields), ' FROM ' . $table];
        if (empty($conditions)) {
            return $sql;
        }
        $where = $params = [];
        foreach ($conditions as $field => $value) {
            if (is_null($value)) {
                $where[] = $field.' is null';
                continue;
            } elseif (is_numeric($field)) {
                $where[] = $value;
                continue;
            }
            $where[] = $field.' = :'.sha1($field);
            $params[sha1($field)] = $value;
        }
        $sql[] = 'WHERE '.implode(' AND ', $where);
        if (!empty($orderBy)) {
            $sql[] = 'ORDER BY '.implode(' ', $orderBy);
        }
        return [implode(PHP_EOL, $sql), $params];
    }

    public function selectFactory(array $fields = []) : Select
    {
        $Select = new Select($fields);
        $Select->setDb($this);
        return $Select;
    }

    public function raiseException(\Exception $e, $rawsql, $params)
    {
        $tok = strtok($rawsql, '?');
        $sql = '';
        $i = 0;
        while($tok !== false) {
            $sql .= $tok . " '" . ($params[$i] ?? '') . "'";
            $tok = strtok('?');
            $i++;
        }
        foreach($params as $k => $p) {
            $sql = str_replace(":{$k}", "'{$p}'", $sql);
        }
        throw new \Exception(sprintf("%s\n<pre>%s</pre>\n", $e->getMessage(), $sql), (int) $e->getCode());
    }

    public function commit()
    {
        $this->connection->commit();
    }

    public function rollback()
    {
        $this->connection->rollback();
    }

    public function connection()
    {
        return $this->connection;
    }
}

<?php

class apiKey
{
    private $farray;

    public function OAuth($key)
    {
        if (!is_string($key) || !in_array(strlen($key), [32, 48], true)) {
            throw new InvalidArgumentException('Incorrect API Format');
        }

        $mysqli = (new DBConnection())->getDBConnect();
        $stmt = $mysqli->prepare('SELECT * FROM ' . TABLE_PREFIX . 'api_key WHERE apiKey = ?');
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if (!$row) {
            throw new Exception('No API Key found.');
        }
        if (!$row['isactive'] ||
            (APIKEY_RESTRICT && $row['ipaddr'] !== ($_SERVER['REMOTE_ADDR'] ?? null))) {
            throw new Exception('API key not found/active or source IP not authorized');
        }

        $this->farray = $row;
        define('CANCREATE', $row['can_create_tickets']);
        define('CANEXECUTE', $row['can_exec_cron']);
    }

    public function getId()
    {
        return (int) $this->farray['id'];
    }

    public function cancreate()
    {
        return $this->farray['can_create_tickets'];
    }

    public function isactive()
    {
        return $this->farray['isactive'];
    }

    public function ippaddr()
    {
        return $this->farray['ipaddr'];
    }
}

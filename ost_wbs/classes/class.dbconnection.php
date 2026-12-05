<?php

class DBConnection
{
    public function getDBConnect()
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $mysqli = new mysqli(DBHOST, DBUSER, DBPASS, DBNAME);
        $mysqli->set_charset('utf8mb4');

        return $mysqli;
    }
}

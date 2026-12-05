<?php

ini_set('display_errors', '0');

$osTicketRoot = getenv('OSTICKET_ROOT');
define('OSTICKET_NATIVE', $osTicketRoot !== false && $osTicketRoot !== '');
if (OSTICKET_NATIVE) {
    $basePath = getenv('OSTICKET_URL_PATH');
    if ($basePath !== false && $basePath !== '') {
        $basePath = trim($basePath, '/');
        define('ROOT_PATH', $basePath === '' ? '/' : '/' . $basePath . '/');
    }
    require_once rtrim($osTicketRoot, '/\\') . '/bootstrap.php';
    Bootstrap::loadConfig();
} else {
    // Database Credentials
    define('DBTYPE',''); // Database type (mysql, sql..)
    define('DBHOST', getenv('OSTICKET_DBHOST') !== false ? getenv('OSTICKET_DBHOST') : ''); // IP Address
    define('DBNAME', getenv('OSTICKET_DBNAME') !== false ? getenv('OSTICKET_DBNAME') : ''); // Database Name
    define('DBUSER', getenv('OSTICKET_DBUSER') !== false ? getenv('OSTICKET_DBUSER') : ''); // Database User
    define('DBPASS', getenv('OSTICKET_DBPASS') !== false ? getenv('OSTICKET_DBPASS') : ''); // Database Password
    // Table prefix
    define('TABLE_PREFIX','ost_');
}

$keyBindings = getenv('OSTICKET_AGENT_KEYS');
$keyBindings = $keyBindings ? json_decode($keyBindings, true) : [];
define('OSTICKET_AGENT_KEYS', is_array($keyBindings) ? $keyBindings : []);
// Accepted ticket status
define('ATSTATUS', array(0,1,2,3,4,5,6,7));

// Check for IP authorization
// Set this to True, if you want your API to be only used by a specific IP Address
// The IP Address is defined in the OSTicket built in form.
define('APIKEY_RESTRICT', OSTICKET_NATIVE);

// Write every successfull request to built in system log
define('WRITE_SYSTEMLOG', true);

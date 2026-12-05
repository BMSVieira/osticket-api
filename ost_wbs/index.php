<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/classes/class.key.php';
require_once __DIR__ . '/classes/class.dbconnection.php';
require_once __DIR__ . '/classes/class.helper.php';
require_once __DIR__ . '/classes/class.nativesupport.php';

class OSTicketAPI
{
    private const ROUTES = [
        'cannedresponse' => ['all'],
        'department' => ['all', 'specific', 'add'],
        'faq' => ['all', 'specific'],
        'organization' => ['all', 'specific', 'users'],
        'status' => ['all'],
        'sla' => ['all', 'specific', 'add', 'delete'],
        'staff' => ['all'],
        'team' => ['all'],
        'tasks' => ['all', 'specific', 'add', 'setstatus'],
        'ticket' => ['all', 'specific', 'add', 'reply', 'close', 'search', 'thread', 'setstatus', 'assign', 'transfer', 'addnote', 'updatefields', 'collaborators', 'addcollaborator', 'attachments', 'detail', 'events', 'changes', 'downloadattachment', 'related', 'link', 'unlink'],
        'topics' => ['all', 'specific', 'fields'],
        'user' => ['all', 'specific', 'add'],
    ];

    public static function open($request)
    {
        try {
            $input = file_get_contents('php://input');
            $body = $_SERVER['REQUEST_METHOD'] === 'GET' && $input === ''
                ? $_GET
                : json_decode($input, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($body) || !is_string($body['query'] ?? null) ||
                !is_string($body['condition'] ?? null)) {
                throw new InvalidArgumentException('Query and condition must be strings.');
            }

            $sort = $body['sort'] ?? null;
            $parameters = $body['parameters'] ?? null;
            if (($sort !== null && !is_string($sort)) ||
                ($parameters !== null && !is_array($parameters))) {
                throw new InvalidArgumentException('Invalid sort or parameters.');
            }
            $query = strtolower($body['query']);
            $method = strtolower($body['condition']);
            $creatingTicket = $query === 'ticket' && $method === 'add';
            foreach ($parameters ?? [] as $name => $value) {
                if ($creatingTicket && $name === 'fields' && is_array($value)) {
                    continue;
                }
                if (!is_scalar($value)) {
                    throw new InvalidArgumentException('Parameter values must be scalar.');
                }
            }

            if (!isset(self::ROUTES[$query])) {
                return self::encode(['status' => 'Error', 'message' => 'Query not found.']);
            }
            if (!in_array($method, self::ROUTES[$query], true)) {
                return self::encode(['status' => 'Error', 'message' => 'Condition not found.']);
            }

            $headers = function_exists('getallheaders')
                ? array_change_key_case(getallheaders() ?: [], CASE_LOWER)
                : [];
            $key = $headers['apikey'] ?? $_SERVER['HTTP_APIKEY'] ?? '';
            $auth = new apiKey();
            $auth->OAuth($key);

            $class = ucfirst($query);
            $start = microtime(true);
            $legacyTicketWrite = $query === 'ticket' && in_array($method, ['add', 'reply', 'close'], true)
                && (!defined('OSTICKET_NATIVE') || !OSTICKET_NATIVE);
            if ($legacyTicketWrite && $creatingTicket && array_key_exists('fields', $parameters ?? [])) {
                throw new RuntimeException('Custom fields require native osTicket integration.');
            }
            if (!$legacyTicketWrite && NativeSupport::handles($query, $method)) {
                $data = (new NativeSupport($auth->getId()))->run($query, $method, $parameters ?? []);
            } else {
                require_once __DIR__ . '/classes/class.' . $query . '.php';
                $data = (new $class())->$method(['sort' => $sort, 'parameters' => $parameters]);
            }
            $elapsed = microtime(true) - $start;

            if (WRITE_SYSTEMLOG) {
                try {
                    Helper::syslog($class, $method, 'Request completed.');
                } catch (Throwable $e) {
                    error_log('osTicket API could not record the successful request.');
                }
            }

            return self::encode(['status' => 'Success', 'time' => $elapsed, 'data' => $data]);
        } catch (JsonException $e) {
            return self::encode(['status' => 'Error', 'data' => 'Invalid JSON body.']);
        } catch (mysqli_sql_exception | OrmException | OrmConfigurationException | Error $e) {
            error_log('osTicket API execution failed (' . get_class($e) . ', code ' . $e->getCode() . ').');
            return self::encode(['status' => 'Error', 'data' => 'Internal server error.']);
        } catch (Exception $e) {
            return self::encode(['status' => 'Error', 'data' => $e->getMessage()]);
        }
    }

    private static function encode(array $response)
    {
        return json_encode($response, JSON_INVALID_UTF8_SUBSTITUTE);
    }
}

echo OSTicketAPI::open($_REQUEST);

<?php

class Ticket 
{
        function compileResults($result)
        {
            return array(
                    'ticket_id'=>$result->ticket_id,
                    'ticket_pid'=>$result->ticket_pid,
                    'number'=>$result->number,
                    'user_id'=>$result->user_id,
                    'user_email_id'=>$result->user_email_id,
                    'status_id'=>$result->status_id,
                    'dept_id'=>$result->dept_id,
                    'sla_id'=>$result->sla_id,
                    'topic_id'=>$result->topic_id,
                    'staff_id'=>$result->staff_id,
                    'team_id'=>$result->team_id,
                    'email_id'=>$result->email_id,
                    'lock_id'=>$result->lock_id,
                    'flags'=>$result->flags,
                    'sort'=>$result->sort,
                    'subject'=>$result->subject,
                    'title'=>$result->title,
                    'body'=>$result->body,
                    'ip_address'=>$result->ip_address,
                    'source'=>$result->source,
                    'source_extra'=>$result->source_extra,
                    'isoverdue'=>$result->isoverdue,
                    'isanswered'=>$result->isanswered,
                    'duedate'=>$result->duedate,
                    'est_duedate'=>$result->est_duedate,
                    'reopened'=>$result->reopened,
                    'closed'=>$result->closed,
                    'lastupdate'=>$result->lastupdate,
                    'created'=>$result->created,
                    'updated'=>$result->updated
            );
        }  

        public function all($parameters)
        {

            // Escape Parameters
            $parameters['parameters'] = Helper::escapeParameters($parameters["parameters"]);

            // Check Request method
            $validRequests = array("GET");
            Helper::validRequest($validRequests);

            // Connect Database
            $Dbobj = new DBConnection(); 
            $mysqli = $Dbobj->getDBConnect();

            switch ($parameters["sort"]) {
                // Sorte by Date
                case "creationDate":

                    // Get Start&End Date
                    $startDate = $parameters['parameters']['start_date'];
                    $endDate = $parameters['parameters']['end_date'];

                    // Query
                    $getTickets = $mysqli->query("SELECT * FROM ".TABLE_PREFIX."ticket INNER JOIN ".TABLE_PREFIX."ticket__cdata ON ".TABLE_PREFIX."ticket.ticket_id = ".TABLE_PREFIX."ticket__cdata.ticket_id INNER JOIN ".TABLE_PREFIX."thread ON ".TABLE_PREFIX."thread.object_id = ".TABLE_PREFIX."ticket.ticket_id AND ".TABLE_PREFIX."thread.object_type = 'T' INNER JOIN ".TABLE_PREFIX."thread_entry ON ".TABLE_PREFIX."thread.id = ".TABLE_PREFIX."thread_entry.thread_id AND ".TABLE_PREFIX."thread_entry.type IN ('M', 'R') WHERE ".TABLE_PREFIX."ticket.created >= '$startDate' and ".TABLE_PREFIX."ticket.created <= '$endDate'");

                break;
                // Sorte by Last Update Date
                case "lastUpdateDate":

                    // Get Start&End Date
                    $startDate = $parameters['parameters']['start_date'];
                    $endDate = $parameters['parameters']['end_date'];

                    // Query
                    $getTickets = $mysqli->query("SELECT * FROM ".TABLE_PREFIX."ticket INNER JOIN ".TABLE_PREFIX."ticket__cdata ON ".TABLE_PREFIX."ticket.ticket_id = ".TABLE_PREFIX."ticket__cdata.ticket_id INNER JOIN ".TABLE_PREFIX."thread ON ".TABLE_PREFIX."thread.object_id = ".TABLE_PREFIX."ticket.ticket_id AND ".TABLE_PREFIX."thread.object_type = 'T' INNER JOIN ".TABLE_PREFIX."thread_entry ON ".TABLE_PREFIX."thread.id = ".TABLE_PREFIX."thread_entry.thread_id AND ".TABLE_PREFIX."thread_entry.type IN ('M', 'R') WHERE ".TABLE_PREFIX."ticket.lastupdate >= '$startDate' and ".TABLE_PREFIX."ticket.lastupdate <= '$endDate'");

                break;
                // Sorte by Status
                case "status":

                    // Check if ticket status is available
                    $tStatus = $parameters["parameters"]["status"];
                    Helper::checkTicketStatus($tStatus);

                    // 0 value does not exist, so it is equal to "all records"
                    switch ($tStatus) {
                        case 0:
                            $getTickets = $mysqli->query("SELECT * FROM ".TABLE_PREFIX."ticket INNER JOIN ".TABLE_PREFIX."ticket__cdata ON ".TABLE_PREFIX."ticket.ticket_id = ".TABLE_PREFIX."ticket__cdata.ticket_id INNER JOIN ".TABLE_PREFIX."thread ON ".TABLE_PREFIX."thread.object_id = ".TABLE_PREFIX."ticket.ticket_id AND ".TABLE_PREFIX."thread.object_type = 'T' INNER JOIN ".TABLE_PREFIX."thread_entry ON ".TABLE_PREFIX."thread.id = ".TABLE_PREFIX."thread_entry.thread_id AND ".TABLE_PREFIX."thread_entry.type IN ('M', 'R')");
                        break;
                        default:
                            $getTickets = $mysqli->query("SELECT * FROM ".TABLE_PREFIX."ticket INNER JOIN ".TABLE_PREFIX."ticket__cdata ON ".TABLE_PREFIX."ticket.ticket_id = ".TABLE_PREFIX."ticket__cdata.ticket_id INNER JOIN ".TABLE_PREFIX."thread ON ".TABLE_PREFIX."thread.object_id = ".TABLE_PREFIX."ticket.ticket_id AND ".TABLE_PREFIX."thread.object_type = 'T' INNER JOIN ".TABLE_PREFIX."thread_entry ON ".TABLE_PREFIX."thread.id = ".TABLE_PREFIX."thread_entry.thread_id AND ".TABLE_PREFIX."thread_entry.type IN ('M', 'R') WHERE ".TABLE_PREFIX."ticket.status_id = '$tStatus'");
                        break;
                    }

                break;
                // Sort Status by Date 
                case "statusByDate":

                    // Get Start&End Date
                    $startDate = $parameters['parameters']['start_date'];
                    $endDate = $parameters['parameters']['end_date'];

                    // Check valid ticket status
                    $tStatus = $parameters["parameters"]["status"];
                    Helper::checkTicketStatus($tStatus);

                    // Query
                    $getTickets = $mysqli->query("SELECT * FROM ".TABLE_PREFIX."ticket INNER JOIN ".TABLE_PREFIX."ticket__cdata ON ".TABLE_PREFIX."ticket.ticket_id = ".TABLE_PREFIX."ticket__cdata.ticket_id INNER JOIN ".TABLE_PREFIX."thread ON ".TABLE_PREFIX."thread.object_id = ".TABLE_PREFIX."ticket.ticket_id AND ".TABLE_PREFIX."thread.object_type = 'T' INNER JOIN ".TABLE_PREFIX."thread_entry ON ".TABLE_PREFIX."thread.id = ".TABLE_PREFIX."thread_entry.thread_id AND ".TABLE_PREFIX."thread_entry.type IN ('M', 'R') WHERE ".TABLE_PREFIX."ticket.created >= '$startDate' and ".TABLE_PREFIX."ticket.created <= '$endDate' AND ".TABLE_PREFIX."ticket.status_id = '$tStatus'");

                break;
                default:
                    throw new Exception("Unknown Parameter.");
                break;
            }

            // Array that stores all results
            $result = array();
            $ownTicket = array();
           
            // get num rows
            $numRows = $getTickets->num_rows;
            $countRows = 1;
            $sameTicket = false;
            
            // Fetch data
            while($PrintTickets = $getTickets->fetch_object())
            {
                    // get whatever ticket id it is
                    if(!$sameTicket) { $sameTicket = $PrintTickets->ticket_id;  }

                    if($PrintTickets->ticket_id != $sameTicket) {  
                        array_push($result, $ownTicket);
                        $sameTicket = $PrintTickets->ticket_id;
                        $ownTicket = array();
                    }

                    // Compile results
                    array_push($ownTicket, self::compileResults($PrintTickets));   

                    if($countRows == $numRows)
                        array_push($result, $ownTicket);

                    $countRows++;
            }
        
            // Check if there are some results in the array
            if(!$result){
                throw new Exception("No items found.");
            }
            
            // build return array
            $returnArray = array('total' => $numRows, 'tickets' => $result); 
            
            // Return values
            return $returnArray;  
        }

        public function specific($parameters)
        {
            
            // Escape Parameters
            $parameters['parameters'] = Helper::escapeParameters($parameters["parameters"]);

            // Check Request method
            $validRequests = array("GET");
            Helper::validRequest($validRequests);

            // Connect Database
            $Dbobj = new DBConnection(); 
            $mysqli = $Dbobj->getDBConnect();
            $tID = $parameters["parameters"]['id'];

            $getTickets = $mysqli->query("SELECT * FROM ".TABLE_PREFIX."ticket INNER JOIN ".TABLE_PREFIX."ticket__cdata ON ".TABLE_PREFIX."ticket.ticket_id = ".TABLE_PREFIX."ticket__cdata.ticket_id INNER JOIN ".TABLE_PREFIX."thread ON ".TABLE_PREFIX."thread.object_id = ".TABLE_PREFIX."ticket.ticket_id AND ".TABLE_PREFIX."thread.object_type = 'T' INNER JOIN ".TABLE_PREFIX."thread_entry ON ".TABLE_PREFIX."thread.id = ".TABLE_PREFIX."thread_entry.thread_id AND ".TABLE_PREFIX."thread_entry.type IN ('M', 'R') WHERE ".TABLE_PREFIX."ticket.ticket_id = '$tID' OR ".TABLE_PREFIX."ticket.number = '$tID'");

            // Array that stores all results
            $result = array();
            $numRows = $getTickets->num_rows;
            
            // Fetch data
            while($PrintTickets = $getTickets->fetch_object()){ array_push($result, self::compileResults($PrintTickets)); }
            
            // Check if there are some results in the array
            if(!$result){
                throw new Exception("No items found.");
            }

            // build return array
            $returnArray = array('total' => $numRows, 'tickets' => $result); 
            
            // Return values
            return $returnArray;  
        }

        public function add($parameters)
        {
            // Escape Parameters
            $parameters['parameters'] = Helper::escapeParameters($parameters["parameters"]);

            // Check Permission
            Helper::checkPermission();

            // Check Request method
            $validRequests = array("POST", "PUT");
            Helper::validRequest($validRequests);

            // Expected parameters
            $expectedParameters = array("title", "subject", "user_id",  "priority_id", "status_id", "dept_id", "sla_id", "topic_id");

            // Check if all paremeters are correct
            Helper::checkRequest($parameters, $expectedParameters);

            $mysqli = (new DBConnection())->getDBConnect();
            $mysqli->begin_transaction();
            try {
                $temporaryNumber = 'API' . bin2hex(random_bytes(6));

                // table - 'ticket'
                $ticket = 'insert into '.TABLE_PREFIX.'ticket (';
                $ticket .= 'number,';
                $ticket .= 'user_id,';
                $ticket .= 'status_id,';
                $ticket .= 'dept_id,';
                $ticket .= 'sla_id,';
                $ticket .= 'topic_id,';
                $ticket .= 'source,';
                $ticket .= 'isoverdue,';
                $ticket .= 'isanswered,';
                $ticket .= 'lastupdate,';
                $ticket .= 'created,';
                $ticket .= 'updated) VALUES ('; 
                $ticket .= '"'.$temporaryNumber.'",';
                $ticket .= ''.Helper::unsignedInteger($parameters["parameters"]["user_id"]).',';
                $ticket .= ''.Helper::unsignedInteger($parameters["parameters"]["status_id"]).',';
                $ticket .= ''.Helper::unsignedInteger($parameters["parameters"]["dept_id"]).',';
                $ticket .= ''.Helper::unsignedInteger($parameters["parameters"]["sla_id"]).',';
                $ticket .= ''.Helper::unsignedInteger($parameters["parameters"]["topic_id"]).',';
                $ticket .= '"API",';
                $ticket .= '0,';
                $ticket .= '0,';   
                $ticket .= 'now(),';                  
                $ticket .= 'now(),';    
                $ticket .= 'now())';    

                $mysqli->query($ticket);
                $last_ticket_id = $mysqli->insert_id;
                $number = 'API' . $last_ticket_id;
                $stmt = $mysqli->prepare('UPDATE ' . TABLE_PREFIX . 'ticket SET number = ? WHERE ticket_id = ?');
                $stmt->bind_param('ss', $number, $last_ticket_id);
                $stmt->execute();

                // table - 'ticket__cdata'
                $ticket__cdata = 'insert into '.TABLE_PREFIX.'ticket__cdata (';
                $ticket__cdata .= 'ticket_id,';
                $ticket__cdata .= 'subject,';
                $ticket__cdata .= 'priority) VALUES (';    
                $ticket__cdata .= ''.$last_ticket_id.',';
                $ticket__cdata .= '"'.$parameters["parameters"]["subject"].'",';
                $ticket__cdata .= ''.Helper::unsignedInteger($parameters["parameters"]["priority_id"]).')';

                // Send query to be executed
                $mysqli->query($ticket__cdata);

                // table - 'thread'
                $thread = 'insert into '.TABLE_PREFIX.'thread (';
                $thread .= 'object_id,';
                $thread .= 'object_type,';
                $thread .= 'created) VALUES (';    
                $thread .= ''.$last_ticket_id.',';
                $thread .= '"T",';
                $thread .= 'now())';    

                $mysqli->query($thread);
                $last_thread_id = $mysqli->insert_id;

                // table - 'thread_entry'
                $thread_entry = 'insert into '.TABLE_PREFIX.'thread_entry (';
                $thread_entry .= 'format,';
                $thread_entry .= 'ip_address,';
                $thread_entry .= 'pid,';
                $thread_entry .= 'thread_id,';
                $thread_entry .= 'staff_id,';
                $thread_entry .= 'user_id,';                
                $thread_entry .= 'type,';
                $thread_entry .= 'poster,';
                $thread_entry .= 'flags,';
                $thread_entry .= 'source,';
                $thread_entry .= 'title,';
                $thread_entry .= 'body,';
                $thread_entry .= 'created,';
                $thread_entry .= 'updated) VALUES (';
                $thread_entry .= '"html",';  
                $thread_entry .= '0,';  
                $thread_entry .= '0,';
                $thread_entry .= ''.$last_thread_id.',';
                $thread_entry .= '0,';
                $thread_entry .= ''.Helper::unsignedInteger($parameters["parameters"]["user_id"]).',';
                $thread_entry .= '"M",';
                $thread_entry .= '"osTicket Support",';
                $thread_entry .= '65,';
                $thread_entry .= '"API",';
                $thread_entry .= '"'.$parameters["parameters"]["title"].'",';
                $thread_entry .= '"<p>'.$parameters["parameters"]["subject"].'</p>",';
                $thread_entry .= 'now(),';    
                $thread_entry .= 'now())';

                // Send query to be executed
                $mysqli->query($thread_entry);
                $mysqli->commit();
                return $last_ticket_id;
            } catch (Throwable $e) {
                $mysqli->rollback();
                throw $e;
            }
        }

        public function reply($parameters)
        {
            // Escape Parameters
            $parameters['parameters'] = Helper::escapeParameters($parameters["parameters"]);

            // Check Permission
            Helper::checkPermission();

            // Check Request method
            $validRequests = array("POST", "PUT");
            Helper::validRequest($validRequests);

            // Expected parameters
            $expectedParameters = array("ticket_id", "body", "staff_id");

            // Check if all paremeters are correct
            Helper::checkRequest($parameters, $expectedParameters);

                // Check if ticket exists
                if($this->checkExists('ticket_id', $parameters["parameters"]['ticket_id'], "ticket") == 0) { throw new Exception("Ticket does not exist."); }
                // Check if staff exists
                if($this->checkExists('staff_id', $parameters["parameters"]['staff_id'], "staff") == 0) { throw new Exception("Staff does not exist."); }

                // Connect Database
                $Dbobj = new DBConnection(); 
                $mysqli = $Dbobj->getDBConnect();

                // Prepare query

                // Get thread ID from Ticket ID
                $stmt = $mysqli->prepare("SELECT * FROM ".TABLE_PREFIX."thread WHERE object_id = ? AND object_type = 'T'");
                $stmt->bind_param('s', $parameters["parameters"]['ticket_id']);
                $stmt->execute();

                $result = $stmt->get_result();
                $row = $result->fetch_object();

                if (!$row) { throw new Exception("Ticket thread does not exist."); }
                $thread_id = $row->id;

                    // Add rows with thread ID
                    $thread = 'insert into '.TABLE_PREFIX.'thread_entry (';
                    $thread .= 'thread_id,';
                    $thread .= 'staff_id,';
                    $thread .= 'body,'; 
                    $thread .= 'source,';   
                    $thread .= 'type,';                                                             
                    $thread .= 'created,';
                    $thread .= 'updated) VALUES (';       
                    $thread .= ''.$thread_id.',';
                    $thread .= ''.Helper::unsignedInteger($parameters["parameters"]["staff_id"]).',';
                    $thread .= '"<p>'.$parameters["parameters"]["body"].'</p>",';
                    $thread .= '"API",';  
                    $thread .= '"R",';                                       
                    $thread .= 'now(),';    
                    $thread .= 'now())';

                    // Send query to be executed
                    $this->execQuery($thread);

                    // Update last response in thread_id
                    $threadUpdate = 'update '.TABLE_PREFIX.'thread SET ';
                    $threadUpdate .= 'lastresponse = now(), ';
                    $threadUpdate .= 'lastmessage = now() WHERE ';       
                    $threadUpdate .= 'id = '.$thread_id.'';

                // Send query to be executed
                $this->execQuery($threadUpdate);
                return (int) $parameters["parameters"]["ticket_id"];
        }

        public function close($parameters)
        {
                    // Check Permission
                    Helper::checkPermission();

                    // Check Request method
                    $validRequests = array("POST", "PUT");
                    Helper::validRequest($validRequests);

                    // Expected parameters
                    $expectedParameters = array("ticket_id", "body", "staff_id","status_id", "team_id", "dept_id", "topic_id", "username");

                    // Check if all paremeters are correct
                    Helper::checkRequest($parameters, $expectedParameters);

                    foreach (['ticket_id', 'staff_id', 'status_id', 'team_id', 'dept_id', 'topic_id'] as $field) {
                        Helper::unsignedInteger($parameters['parameters'][$field]);
                    }
                    $escaped = Helper::escapeParameters($parameters['parameters']);

                    // Connect Database
                    $Dbobj = new DBConnection(); 
                    $mysqli = $Dbobj->getDBConnect();

                    // Prepare date to send to reply function
                    $sendParam["parameters"]["ticket_id"] = $parameters["parameters"]['ticket_id'];
                    $sendParam["parameters"]["body"] = $parameters["parameters"]['body'];
                    $sendParam["parameters"]["staff_id"] = $parameters["parameters"]['staff_id'];

                    // Set Reply
                    self::reply($sendParam);

                    // Get thread ID from Ticket ID
                    $stmt = $mysqli->prepare("SELECT * FROM ".TABLE_PREFIX."thread WHERE object_id = ? AND object_type = 'T'");
                    $stmt->bind_param('s', $parameters["parameters"]['ticket_id']);
                    $stmt->execute();

                    $result = $stmt->get_result();
                    $row = $result->fetch_object();
                    if (!$row) { throw new Exception("Ticket thread does not exist."); }
                $thread_id = $row->id;

                    // Update ticket status
                    $ticketStatusUpdate = 'update '.TABLE_PREFIX.'ticket SET ';
                    $ticketStatusUpdate .= 'status_id = '.Helper::unsignedInteger($parameters["parameters"]["status_id"]).', ';
                    $ticketStatusUpdate .= 'updated = now() WHERE ';       
                    $ticketStatusUpdate .= 'ticket_id = '.Helper::unsignedInteger($parameters["parameters"]["ticket_id"]).'';

                    // Insert into event thread
                    $threadEvent = 'insert into '.TABLE_PREFIX.'thread_event (';
                    $threadEvent .= 'thread_id,';
                    $threadEvent .= 'thread_type,';
                    $threadEvent .= 'event_id,'; 
                    $threadEvent .= 'staff_id,';   
                    $threadEvent .= 'team_id,';                                                             
                    $threadEvent .= 'dept_id,';
                    $threadEvent .= 'topic_id,';
                    $threadEvent .= 'username,';
                    $threadEvent .= 'timestamp) VALUES (';       
                    $threadEvent .= ''.$thread_id.',';
                    $threadEvent .= '"T",';
                    $threadEvent .= '2,';
                    $threadEvent .= ''.Helper::unsignedInteger($parameters["parameters"]["staff_id"]).',';
                    $threadEvent .= ''.Helper::unsignedInteger($parameters["parameters"]["team_id"]).',';
                    $threadEvent .= ''.Helper::unsignedInteger($parameters["parameters"]["dept_id"]).',';
                    $threadEvent .= ''.Helper::unsignedInteger($parameters["parameters"]["topic_id"]).',';
                    $threadEvent .= '"'.$escaped["username"].'",';
                    $threadEvent .= 'now())';

                    // Send query to be executed
                    $this->execQuery($threadEvent);

                // Send query to be executed
                $this->execQuery($ticketStatusUpdate);
                return (int) $parameters["parameters"]["ticket_id"];
        }

        private function execQuery($string)
        {
            // Connect Database
            $Dbobj = new DBConnection(); 
            $mysqli = $Dbobj->getDBConnect();

            $mysqli->query($string);
        }

        private function checkExists($field, $value, $table)
        {
            // Connect Database
            $Dbobj = new DBConnection(); 
            $mysqli = $Dbobj->getDBConnect();

            // Check if already exists
            $stmt = $mysqli->prepare("SELECT * FROM ".TABLE_PREFIX."".$table." WHERE ".$field." = ?");
            $stmt->bind_param('s', $value);
            $stmt->execute();

            $result = $stmt->get_result();
            $numRows = $result->num_rows;

            return $numRows;
        }

}
?>

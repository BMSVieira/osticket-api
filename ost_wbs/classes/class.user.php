<?php
class User 
{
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
                    $getUser = $mysqli->query("SELECT * FROM ".TABLE_PREFIX."user WHERE ".TABLE_PREFIX."user.created >= '$startDate' and ".TABLE_PREFIX."user.created <= '$endDate'");

                break;
                default:
                    throw new Exception("Unknown Parameter.");
                break;
            }

            // Array that stores all results
            $result = array();
            $numRows = $getUser->num_rows;
            
            // Fetch data
            while($PrintUsers = $getUser->fetch_object())
            {
                    array_push($result,
                        array(
                            'user_id'=>$PrintUsers->id,
                            'name'=>$PrintUsers->name,
                            'created'=>$PrintUsers->created
                      ));   

            }
        
            // Check if there are some results in the array
            if(!$result){
                throw new Exception("No items found.");
            }
            
            // build return array
            $returnArray = array('total' => $numRows, 'users' => $result); 
            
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


            switch ($parameters["sort"]) {

                // Sorte by ID
                case "id":

                    // Get ID
                    $uID = $parameters["parameters"]["id"];
                    // set query
                    $getUser = $mysqli->query("SELECT * FROM ".TABLE_PREFIX."user WHERE ".TABLE_PREFIX."user.id = '$uID'");

                break;
                // Sorte by Email
                case "email":

                    // Get Email
                    $uEmail = $parameters["parameters"]["email"];
                    // set query
                    $getUser = $mysqli->query("SELECT * FROM ".TABLE_PREFIX."user INNER JOIN ".TABLE_PREFIX."user_email ON ".TABLE_PREFIX."user.id = ".TABLE_PREFIX."user_email.user_id WHERE ".TABLE_PREFIX."user_email.address = '$uEmail'");

                break;
                default:
                    throw new Exception("Unknown Parameter.");
                break;
            }


            // Array that stores all results
            $result = array();
            $numRows = $getUser->num_rows;
            
            // Fetch data
            while($PrintUsers = $getUser->fetch_object())
            {
                    array_push($result,
                        array(
                            'user_id'=>$PrintUsers->id,
                            'name'=>$PrintUsers->name,
                            'created'=>$PrintUsers->created
                      ));     
            }
        
            // Check if there are some results in the array
            if(!$result){
                throw new Exception("No items found.");
            }

            // build return array
            $returnArray = array('total' => $numRows, 'users' => $result); 
            
            // Return values
            return $returnArray;  
        }

        public function add($parameters)
        {

            // Check Permission
            Helper::checkPermission();

            // Check Request method
            $validRequests = array("POST", "PUT");
            Helper::validRequest($validRequests);

            // Expected parameters
            $expectedParameters = array("name", "email", "password", "timezone", "phone", "org_id", "default_email_id", "status");

            // Check if all paremeters are correct
            Helper::checkRequest($parameters, $expectedParameters);

                $email = $parameters["parameters"]["email"];
                // Escape parameters
                $parameters['parameters'] = Helper::escapeParameters($parameters["parameters"]);

                // Prepare query
                if($this->checkExists('address', $email, "user_email") > 0) { throw new Exception("This email is already being used by a user."); }

            $mysqli = (new DBConnection())->getDBConnect();
            $mysqli->begin_transaction();
            try {
                // table - 'user'
                $user = 'insert into '.TABLE_PREFIX.'user (';
                $user .= 'org_id,';
                $user .= 'default_email_id,';
                $user .= 'status,';
                $user .= 'name,';
                $user .= 'created,';
                $user .= 'updated) VALUES ('; 
                $user .= ''.Helper::unsignedInteger($parameters["parameters"]["org_id"]).',';
                $user .= ''.Helper::unsignedInteger($parameters["parameters"]["default_email_id"]).',';
                $user .= ''.Helper::unsignedInteger($parameters["parameters"]["status"]).',';
                $user .= '"'.$parameters["parameters"]["name"].'",';                
                $user .= 'now(),';    
                $user .= 'now())';    

                // Send query to be executed
                $mysqli->query($user);

                // Get inserted user ID
                $last_user_id = $mysqli->insert_id;
              
                // table - 'user__cdata'
                $user__cdata = 'insert into '.TABLE_PREFIX.'user__cdata (';
                $user__cdata .= 'user_id,';
                $user__cdata .= 'email,';
                $user__cdata .= 'name,';
                $user__cdata .= 'phone) VALUES ('; 
                $user__cdata .= ''.$last_user_id.',';
                $user__cdata .= '"'.$parameters["parameters"]["email"].'",';
                $user__cdata .= '"'.$parameters["parameters"]["name"].'",';
                $user__cdata .= '"'.$parameters["parameters"]["phone"].'")';

                // Send query to be executed
                $mysqli->query($user__cdata);

                // table - 'user_email'
                $user_email = 'insert into '.TABLE_PREFIX.'user_email (';
                $user_email .= 'user_id,';
                $user_email .= 'address) VALUES ('; 
                $user_email .= ''.$last_user_id.',';
                $user_email .= '"'.$parameters["parameters"]["email"].'")';    

                // Send query to be executed
                $mysqli->query($user_email);
                if ((int) $parameters["parameters"]["default_email_id"] === 0) {
                    $email_id = $mysqli->insert_id;
                    $stmt = $mysqli->prepare('UPDATE ' . TABLE_PREFIX . 'user SET default_email_id = ? WHERE id = ?');
                    $stmt->bind_param('ss', $email_id, $last_user_id);
                    $stmt->execute();
                }

                // table - 'ost_user_account'
                $user_account = 'insert into '.TABLE_PREFIX.'user_account (';
                $user_account .= 'user_id,';
                $user_account .= 'status,';
                $user_account .= 'timezone,';
                $user_account .= 'passwd,';
                $user_account .= 'registered) VALUES ('; 
                $user_account .= ''.$last_user_id.', ';
                $user_account .= '1, ';
                $user_account .= '"'.$parameters["parameters"]["timezone"].'", ';
                $user_account .= '"'.$parameters["parameters"]["password"].'", ';   
                $user_account .= 'now())';      

                // Send query to be executed
                $mysqli->query($user_account);
                $mysqli->commit();
                return $last_user_id;
            } catch (Throwable $e) {
                $mysqli->rollback();
                throw $e;
            }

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

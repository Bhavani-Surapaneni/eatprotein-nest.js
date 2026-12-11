<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\UserModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class User extends BaseController
{
    
    
    public function addiOSUser(){
	
	error_log('I am in addiOSUser');
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
            $errors = $this->validateRequest($input,'signup');
            if(!empty($errors)){
    		 return   $this->publisResultData(false,json_encode($errors),BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_METHOD_NOT_ALLOWED,BaseController::HTTP_METHOD_NOT_ALLOWED, $errors);
    		}else{
    		    $data = array();
    		    $data['name'] = $input['name'];
    		    $data['email'] = $input['email'];
    		    $data['phone'] = $input['phone'];
    		    $data['role_id'] = $input['role_id'];
    		    $data['password'] = $input['password'];
    		    
    		     if(!empty($input['superUserId'])){
    		         $data['super_user_id'] = $input['superUserId'];     
    		     }
    		     
    		      if(!empty($input['organizationId'])){
    		         $data['organization_id'] = $input['organizationId'];     
    		     }
    		    
    		     if(!empty($input['status'])){
    		         $data['status'] = $input['status'];     
    		     }
    		     
    		     if(!empty($input['token'])){
    		         $data['notification_token'] = $input['token'];     
    		     }
    		     
    		     if(!empty($input['foShare'])){
    		         $data['fo_share'] = $input['foShare'];     
    		     }
    		     
    		     if(!empty($input['osType'])){
    		         $data['os_type'] = $input['osType'];     
    		     }
    		     
    		     if(!empty($input['referBy'])){
    		         $data['refer_by'] = $input['referBy'];     
    		     }
    		     
    		     if(!empty($input['referCode'])){
    		         $data['referrer_code'] = $input['referCode'];     
    		     }
    		      //$codeModel = model('App\Models\CodeModel');
    		      //$pcode = $codeModel->find(1);

             
                
    		      //if(!empty($pcode)){
    		      // $rCode = (($pcode['ref_code'])+1);
    		      //  $data['referralcode'] = "EPA".$rCode;
    		      //  $userModel
            //         ->where('id', 1)
            //         ->set(['code' => $rCode])
            //         ->update();
    		        
    		      //}else{
    		      //  $data['referralcode'] = "EPU".substr($input['phone'], -4);
    		      //}
    		     
                try{
                    $userModel = model('App\Models\UserModel');
    			$user_id = $userModel->insert($data);
    			$data['id'] = $user_id;
    			unset($data['password']);
    
    	        return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
    			}catch (\CodeIgniter\UnknownFileException $e)
                {
               
                die($e->getMessage());
                }
    			
    		}
	    }else{
	        
           return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	
	
    public function addUser(){
	
	error_log('I am in addUser');
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
           // $errors = $this->validateRequest($input,'signup');
          //  if(!empty($errors)){
    	//	 return   $this->publisResult(false,json_encode($errors),BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_METHOD_NOT_ALLOWED,BaseController::HTTP_METHOD_NOT_ALLOWED);
    	//	}else{
    		    $data = array();
    		    $data['name'] = $input['name'];
    		    $data['email'] = $input['email'];
    		    $data['phone'] = $input['phone'];
    		    $data['role_id'] = $input['role_id'];
    		    $data['password'] = $input['password'];
    		    
    		     if(!empty($input['superUserId'])){
    		         $data['super_user_id'] = $input['superUserId'];     
    		     }
    		     
    		     // if role 5 (User) consider, its user default location. --BK
    		     
    		     if(!empty($input['city'])){
    		         $data['city'] = $input['city'];     
    		     }
    		     
    		   if(!empty($input['dbLat'])){
    		         $data['db_latitude'] = $input['dbLat'];     
    		     }
    		     
    		     if(!empty($input['dbLng'])){
    		         $data['db_longitude'] = $input['dbLng'];     
    		     }
    		     
    		        if(!empty($input['foShare'])){
    		         $data['fo_share'] = $input['foShare'];     
    		     }
    		     
    		      if(!empty($input['radius'])){
    		         $data['radius'] = $input['radius'];     
    		     }
    		     
    		      if(!empty($input['organizationId'])){
    		         $data['organization_id'] = $input['organizationId'];     
    		     }
    		    
    		     if(!empty($input['status'])){
    		         $data['status'] = $input['status'];     
    		     }
    		     
    		     if(!empty($input['token'])){
    		         $data['notification_token'] = $input['token'];     
    		     }
    		     
    		     if(!empty($input['osType'])){
    		         $data['os_type'] = $input['osType'];     
    		     }
    		     
    		    
    		     if(!empty($input['referBy'])){
    		         $data['refer_by'] = $input['referBy'];     
    		     }
    		     
    		     if(!empty($input['referCode'])){
    		         $data['referrer_code'] = $input['referCode'];     
    		     }
    		  //   $codeModel = model('App\Models\CodeModel');
    		  //    $code = $codeModel->find(1);
    		  //   if(!empty($code)){
    		  //     $rCode = (($code['ref_code'])+1);
    		  //      $data['referralcode'] = "EPU".$rCode;
    		  //      $codeModel
        //             ->where('id', 1)
        //             ->set(['ref_code' => $rCode])
        //             ->update();
    		        
    		  //    }else{
    		  //      $data['referralcode'] = "EPU".substr($input['phone'], -4);
    		  //    }
    		     $data['referralcode'] = "EPU".strtoupper(substr($input['name'], -2)).substr($input['phone'], -4);
                try{
                    $userModel = model('App\Models\UserModel');
    			$user_id = $userModel->insert($data);
    			$data['id'] = $user_id;
    			unset($data['password']);
                 $result = $userModel->checkUser($input['phone']);
                //   // To Admin
                //   $requestModel = model('App\Models\OrderModel');
                //             $auInfo = $requestModel->getAdminTokens(); 
                //             if(!empty($auInfo)){
                //                 //fFP4c4RoWMvDJYmxC7Oo3o:APA91bGjuV805nPLFRtfJ4riTi5y57EGg1xnkDpBBoXmoiRPDUYcx03-LMKftZKG2ijyyhGgRDQoZPyWDchaeegsrww_eRv7ZGFU703lu8eMtlqMEvSNi6hqmMl1khCZJZiXM9PQDPsw    $this->fcm_notification($auInfo->notification_token,"EatpPotein Users","New User Created.","","", $auInfo->os_type,"");
                                
                //                 $this->fcm_notification("fFP4c4RoWMvDJYmxC7Oo3o:APA91bGjuV805nPLFRtfJ4riTi5y57EGg1xnkDpBBoXmoiRPDUYcx03-LMKftZKG2ijyyhGgRDQoZPyWDchaeegsrww_eRv7ZGFU703lu8eMtlqMEvSNi6hqmMl1khCZJZiXM9PQDPsw","EatpPotein Users","New User Created.","","", $auInfo->os_type,"");
                //                 }
                                
    	        return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
    			}catch (\CodeIgniter\UnknownFileException $e)
                {
               
                die($e->getMessage());
                }
    			
    		}
	   // }else{
	        
    //       return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	   // }

	}
	
	 public function login(){
	
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
            $errors = $this->validateRequest($input,'login');
            if(!empty($errors)){
    		 return   $this->publisResult(false,$errors,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_METHOD_NOT_ALLOWED,BaseController::HTTP_METHOD_NOT_ALLOWED);
    		}else{
    		   
    		 
                try{
                    $userModel = model('App\Models\UserModel');
    			 $data = $userModel->login($input['username'],$input['password']);
    			
    		   if(is_string($data) && (strcmp($data, 'Password doest not match') == 0 || strcmp($data, 'User does not exist')==0)){
    			    return	$this->publisResult(false,$data,$data,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	
    			}else{
    			   	return $this->publisResult(true,$data,BaseController::USER_LOGIN_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
    			}
    			
    	    
    			}catch (\CodeIgniter\UnknownFileException $e)
                {
               
                die($e->getMessage());
                }
    			
    		}
	    }else{
	        
            return	$this->publisResult(false,null,BaseController:: NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	public function checkUser(){
	
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
            $errors = $this->validateRequest($input,'mobile');
            if(!empty($errors)){
    		 return   $this->publisResult(false,$errors,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_METHOD_NOT_ALLOWED,BaseController::HTTP_METHOD_NOT_ALLOWED);
    		}else{
    		   
    		 
               try{
                    $userModel = model('App\Models\UserModel');
    			 $data = $userModel->checkUser($input['username']);
    			
    		   if(is_string($data) && (strcmp($data, 'Password doest not match') == 0 || strcmp($data, 'User does not exist')==0)){
    			    return	$this->publisResult(false,null,$data,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	
    			}else{
    			   	return $this->publisResult(true,$data,BaseController::USER_LOGIN_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
    			}
    			
    	    
    			}catch (\CodeIgniter\UnknownFileException $e)
                {
               
                die($e->getMessage());
                }
    			
    		}
	    }else{
	        
            return	$this->publisResult(false,null,BaseController:: NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	
		public function checkStoreUser(){
	
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
            $errors = $this->validateRequest($input,'mobile');
            if(!empty($errors)){
    		 return   $this->publisResult(false,$errors,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_METHOD_NOT_ALLOWED,BaseController::HTTP_METHOD_NOT_ALLOWED);
    		}else{
    		   
    		 
               try{
                    $userModel = model('App\Models\UserModel');
    			 $data = $userModel->checkUserStore($input['username']);
    			
    		   if(is_string($data) && (strcmp($data, 'Password doest not match') == 0 || strcmp($data, 'User does not exist')==0)){
    			    return	$this->publisResult(false,null,$data,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	
    			}else{
    			   	return $this->publisResult(true,$data,BaseController::USER_LOGIN_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
    			}
    			
    	    
    			}catch (\CodeIgniter\UnknownFileException $e)
                {
               
                die($e->getMessage());
                }
    			
    		}
	    }else{
	        
            return	$this->publisResult(false,null,BaseController:: NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	public function update(){
	
	if($this->checkRequestMethod(BaseController::REQ_PUT) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		    $data = array();
    		    
    		    if(!empty($input['name'])){
    		         $data['name'] = $input['name'];     
    		     }
    		     
    		     if(!empty($input['email'])){
    		         $data['email'] = $input['email'];     
    		     }
    		     
    		     if(!empty($input['radius'])){
    		         $data['radius'] = $input['radius'];     
    		     }
    		     
    		     if(!empty($input['phone'])){
    		         $data['phone'] = $input['phone'];     
    		     }
    		     
    		     if(!empty($input['roleId'])){
    		         $data['role_id'] = $input['roleId'];     
    		     }
    		     
    		        if(!empty($input['foShare'])){
    		         $data['fo_share'] = $input['foShare'];     
    		     }
    		     
    		     if(!empty($input['password'])){
    		         $data['password'] = $input['password'];     
    		     }
    		     
    		      if(!empty($input['superUserId'])){
    		         $data['super_user_id'] = $input['superUserId'];     
    		     }
    		     
    		      if(!empty($input['organizationId'])){
    		         $data['organization_id'] = $input['organizationId'];     
    		     }
    		     
    		     if(!empty($input['token'])){
    		         $data['notification_token'] = $input['token'];     
    		     }
    		     
    		     if(!empty($input['osType'])){
    		         $data['os_type'] = $input['osType'];     
    		     }
    		     
    		     if(!empty($input['deviceMeta'])){
    		         $data['device_meta'] = $input['deviceMeta'];     
    		     }
    		    
    		     if(!empty($input['status'])){
    		         $data['status'] = $input['status'];     
    		     }
    		     
    		     if(!empty($input['dbLat'])){
    		         $data['db_latitude'] = $input['dbLat'];     
    		     }
    		     
    		     if(!empty($input['dbLng'])){
    		         $data['db_longitude'] = $input['dbLng'];     
    		     }
    		    
    		  if(!empty($input['city'])){
    		         $data['city'] = $input['city'];     
    		     }
    		  if(!empty($input['db_status'])){
    		         $data['db_status'] = $input['db_status'];     
    		     }
    		     
    	
    		     
    		 
                try{
                    $userModel = model('App\Models\UserModel');
                    $userModel->update($input['id'], $data);
    			
    			$data['id'] = $input['id'];
    			
    	    	if(!empty($input['password'])){
    		        	unset($data['password']);  
    		     }
    		
    
    	    	return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
    			}catch (\CodeIgniter\UnknownFileException $e)
                {
               
                die($e->getMessage());
                }
    			
    		
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
		public function checkReferCode(){
		if($this->checkRequestMethod(BaseController::REQ_GET)){
			$referCode  = $this->request->getVar('referCode');
			$userModel = model('App\Models\UserModel');
			$users = $userModel->checkReferUser($referCode);
		
			if(!empty($users)){
				return $this->publisResult(true,$users,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function userWallet(){
		if($this->checkRequestMethod(BaseController::REQ_GET)){
			$userId  = $this->request->getVar('userId');
			$userModel = model('App\Models\UserWalletModel');
			$users = $userModel->getWalletAmount($userId);
		
		//	if(!empty($users)){
				return $this->publisResult(true,$users,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
// 			}else{
// 				return $this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
// 			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function walletTransactions(){
	    
		if($this->checkRequestMethod(BaseController::REQ_GET)){
			$userId  = $this->request->getVar('userId');
			$userModel = model('App\Models\WalletLogModel');
			$users = $userModel->getWalletTransactions($userId);
		
			if(!empty($users)){
				return $this->publisResult(true,$users,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	

	// NOT WORKING --Bharath
	public function listDeletedUsers(){
		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$userModel = model('App\Models\UserModel');
			$users =$userModel->onlyDeleted()->findAll();
			
			if(!empty($users)){
				return $this->publisResult(true,$users,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_NO_CONTENT,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}

	public function listUsers(){
		if($this->checkRequestMethod(BaseController::REQ_GET)){
			$role  = $this->request->getVar('role');
			$id  = $this->request->getVar('id');
			$storeId  = $this->request->getVar('storeId');
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
			$status = $this->request->getVar('status');
			$orgId = $this->request->getVar('orgId');
			$superUserId = $this->request->getVar('superUserId');
	
			$userModel = model('App\Models\UserModel');
			$users = $userModel->getUsers($id,$role,$limit,$offset,$status,$orgId,$superUserId);
		
			if(!empty($users)){
				return $this->publisResult(true,$users,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
	public function getNearbyUsers(){
	    
	    	if($this->checkRequestMethod(BaseController::REQ_GET)){
			$lat  = $this->request->getVar('lat');
			$lng  = $this->request->getVar('lng');
			$city  = $this->request->getVar('city');
			$roleId  = $this->request->getVar('roleId');
	    	$superUserId= $this->request->getVar('superUserId');
	
			$userModel = model('App\Models\UserModel');
			$users = $userModel->getNearbyUsers($lat,$lng,$city,$superUserId,$roleId);
		
			if(!empty($users)){
				return $this->publisResult(true,$users,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}

	public function delete(){
		if($this->checkRequestMethod(BaseController::REQ_GET) && !empty($this->request->getVar('id'))){
			$id  = $this->request->getVar('id');
			
			$userModel = model('App\Models\UserModel');
			$couponModel = model('App\Models\CouponModel');
			$UserDeletedModel = model('App\Models\UserDeletedModel');
			$userAddressModel = model('App\Models\UserAddressModel');
			
			$user = $userModel->find($id);
	
			if(!empty($user)){
		
		
		        $data = array();
    		    $data['phone'] = $user['phone'];      
			    $result=$UserDeletedModel->insert($data);
			    
			    
			    $uAddressModel = model('App\Models\UserAddressModel');
				$uAddressModel->where('user_id', $id)->delete();
				
				$userModel
                    ->where('refer_by', $id)
                    ->set(['referrer_code' => "",'refer_by' => "",])
                    ->update();
                    
                
				$couponModel->where('user_id', $id)->delete();
				$userAddressModel->where('user_id', $id)->delete();
				$userModel->delete($id);
			
				
				return $this->publisResult(true,null,BaseController::RECORD_DELETED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_NO_CONTENT,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
		
	}
	
	public function updatePassword(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		    $data = array();
    		    $userModel = model('App\Models\UserModel');
    		    
    		    if(!empty($input['oldPassword'])){
    		        $resData =  $userModel->checkPassword($input['id'],$input['oldPassword']);     
    		        
    		        
    		        if(is_string($resData) && (strcmp($resData, 'Password doest not match') == 0 || strcmp($resData, 'User does not exist')==0)){
    		            
    			        return	$this->publisResult(false,null,$resData,BaseController::HTTP_OK,BaseController::HTTP_OK);	
        			
    		        }else{
    		            
    		             if(!empty($input['password'])){
    		                $data['password'] = $input['password'];     
    		             }
    		     
        			    try{
                  
                            $userModel->update($input['id'], $data);
            			
            			$data['id'] = $input['id'];
            			unset($data['password']);
            
            	    	return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
            			}catch (\CodeIgniter\UnknownFileException $e)
                        {
                       
                        die($e->getMessage());
                        return	$this->publisResult(false,null,"Error",BaseController::HTTP_OK,BaseController::HTTP_OK);	
                        }
        			}
    		    }
    		  

    		
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
		public function resetPassword(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		    $data = array();
    		    $userModel = model('App\Models\UserModel');
    		    
    		             if(!empty($input['password'])){
    		                $data['password'] = $input['password'];     
    		             }
    		     
        			    try{
                  
                            $userModel->update($input['id'], $data);
            			
            			$data['id'] = $input['id'];
            			unset($data['password']);
            
            	    	return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
            			}catch (\CodeIgniter\UnknownFileException $e)
                        {
                       
                        die($e->getMessage());
                        return	$this->publisResult(false,null,"Error",BaseController::HTTP_OK,BaseController::HTTP_OK);	
                       }
        	
    		   
    		  

    		
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
		public function imageUpload() { 
	    
        helper(['form', 'url']);
        
        $id  = $this->request->getVar('id');
        
        $input = $this->validate([
            'file' => [
                'uploaded[file]',
                'mime_in[file,image/jpg,image/jpeg,image/png]',
                'max_size[file,5024]',
            ]
        ]);
    
    
        if (!$input) {
          return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
        } else {
            
            $imagePath = 'images/user/';
            $img = $this->request->getFile('file')->store($imagePath, $id.'.jpg');;

            $data = [
              'image_path' =>  'api/writable/uploads/'.$img  
            ];
            
          $requestModel = model('App\Models\UserModel');
    
            $result = $requestModel->update($id, $data);
          	return $this->publisResult(true,$result,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
        }
    }

// 	public function imageUpload() { 
	    
//         helper(['form', 'url']);
        
//         $id  = $this->request->getVar('id');
        
//         $input = $this->validate([
//             'file' => [
//                 'uploaded[file]',
//                 'mime_in[file,image/jpg,image/jpeg,image/png]',
//                 'max_size[file,1024]',
//             ]
//         ]);
    
    
//         if (!$input) {
//           return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
//         } else {
            
//             $imagePath = "images/users/$id/";
//             $img = $this->request->getFile('file')->store($imagePath, $id.'.jpg');;

//             $data = [
//               'image_path' =>  base_url().'/api/writable/uploads/'.$img  
//             ];
            
//           $requestModel = model('App\Models\UserModel');
    
//             $result = $requestModel->update($id, $data);
//           	return $this->publisResult(true,$result,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
//         }
//     }
    
    public function sendNotification(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
         
            
	       $data =  $this->fcm_notification("fFP4c4RoWMvDJYmxC7Oo3o:APA91bGjuV805nPLFRtfJ4riTi5y57EGg1xnkDpBBoXmoiRPDUYcx03-LMKftZKG2ijyyhGgRDQoZPyWDchaeegsrww_eRv7ZGFU703lu8eMtlqMEvSNi6hqmMl1khCZJZiXM9PQDPsw","Order Request","body","49", "3","ANDROID","4");
			
			  	return $this->publisResult($this->getAuthToken(),$data,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
    
    
    
    public function fcm_notification($token_id,$title,$comment,$id,$stoId, $osType,$storeId) {
       
      
	$key = $this->getAuthToken();
	$msg = array
	(
		
		'title'		=> $title,
		'body' =>$comment
		
		
	);
 
//  'app_message_type'=>'order',
// 		'id' => $id,
// 		'content' 	=> $comment,
// 		'text' => $comment,
// 		'sound'=>'default',
// 		'badge'=>'1',
// 		'storeOrderId'=>$stoId,
// 		'storeId'=>$storeId
 
	$fields;
// 	if($osType == "ANDROID") {
// 	    $fields = array("message"=>array(
// 	        'token' => $token_id,
// 	        'notification' => $msg
// 	        ));
// 	}
// 	else {
// 	    $fields = array(
// 	        'to'=> array($token_id),
// 	        'notification' => $msg,
// 	        'priority'=>'high'
// 	        );
// 	}
	 
	 
	   $fields = array("message"=>array(
	        'token' => $token_id,
	        'notification' => $msg
	        ));
	        
	$headers = array
	(
		'Authorization: Bearer '. $key,
		'Content-Type: application/json'
	);
	

 
 //Send the request
	$ch = curl_init();

	curl_setopt( $ch,CURLOPT_URL, 'https://fcm.googleapis.com/v1/projects/eatprotein-1d655/messages:send' );
	curl_setopt($ch, CURLOPT_POST, true);
	curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
	curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
	
	
	$result = curl_exec($ch);
	if ($result === FALSE) {
		die('FCM Send Error: ' . curl_error($ch));
	}
        print_r($result);
	curl_close($ch);
//	return $result;
	}
  

}
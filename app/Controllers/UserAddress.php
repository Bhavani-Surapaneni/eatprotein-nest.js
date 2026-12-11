<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class UserAddress extends BaseController
{
      
   
	public function update(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);


	
    		  // if(empty($input['id'])){

    				// $errors = $this->validateRequest($input,'userAddress');
    				// if(!empty($errors)){
    				//  return   $this->publisResult(false,$errors,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_METHOD_NOT_ALLOWED,BaseController::HTTP_METHOD_NOT_ALLOWED);
    				// }
    		  // }
    		   
    		  
					$data = array();
					if(!empty($input['userId'])){
						$data['user_id'] = $input['userId'];     
					}
					
					if(!empty($input['name'])){
						$data['name'] = $input['name'];     
					}
					
						if(!empty($input['phone'])){
						$data['phone'] = $input['phone'];     
					}
                    	if(!empty($input['type'])){
						$data['type'] = $input['type'];     
					}
					
					if(!empty($input['area'])){
						$data['area'] = $input['area'];     
					}
					
					
					if(!empty($input['city'])){
						$data['city'] = $input['city'];     
					}
					
					if(!empty($input['location'])){
						$data['location'] = $input['location'];     
					}
					
					
					if(!empty($input['state'])){
						$data['state'] = $input['state'];     
					}
					
						if(!empty($input['address'])){
						$data['address'] = $input['address'];     
					}
					
					if(!empty($input['pincode'])){
						$data['pincode'] = $input['pincode'];     
					}
					
					if(!empty($input['placeId'])){
						$data['place_id'] = $input['placeId'];     
					}
					
					if(!empty($input['latitude'])){
						$data['latitude'] = $input['latitude'];     
					}
					
					if(!empty($input['longitude'])){
						$data['longitude'] = $input['longitude'];     
					}
					
					if(!empty($input['flatApartment'])){
						$data['flat_apartment'] = $input['flatApartment'];     
					}
					
					if(!empty($input['landmark'])){
						$data['landmark'] = $input['landmark'];     
					}
					
					
				
				
						if(!empty($input['status'])){
						$data['status'] = $input['status'];     
					}
				   
						   $requestModel = model('App\Models\UserAddressModel');
						   if(!empty($input['id'])){
							   $requestModel->update($input['id'], $data);
							   $data['id'] = $input['id'];
						   }else{
							  
							   $insert_id = $requestModel->insert($data);
							   $data['id'] = $insert_id;
						   }
   
					return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			
    		    
    		    
			
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	public function list(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $status = $this->request->getVar('status');
	        $city = $this->request->getVar('city');
	        $state = $this->request->getVar('state');
	        $area = $this->request->getVar('area');
	         $userId = $this->request->getVar('userId');
	         $landmark = $this->request->getVar('landmark');
	
	        if(!empty($userId)){
	            	$requestModel = model('App\Models\UserAddressModel');
			
			$list = $requestModel->getAddressList($limit,$offset,$status,$city,$state,$area,$userId,$landmark);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
	        }  else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_OK);	 
            
	    }   
		
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_OK);	 
            
	    }
	}

	public function delete(){
		if($this->checkRequestMethod(BaseController::REQ_GET) && !empty($this->request->getVar('id'))){
			$id  = $this->request->getVar('id');

			$requestModel = model('App\Models\UserAddressModel');
			$record = $requestModel->withDeleted()->find($id);
			if(!empty($record)){
			
				$requestModel->delete($id);
				return $this->publisResult(true,null,BaseController::RECORD_DELETED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_NO_CONTENT,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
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
                'max_size[file,1024]',
            ]
        ]);
    
    
        if (!$input) {
           return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
        } else {
            
            $imagePath = 'images/event/';
            $img = $this->request->getFile('file')->store($imagePath, $id.'.jpg');;

            $data = [
               'image_path' => 'api/writable/uploads/'.$img  
            ];
            
           $requestModel = model('App\Models\UserAddressModel');
    
            $result = $requestModel->update($id, $data);
           	return $this->publisResult(true,$result,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
        }
    }

}
<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class StoreRecent extends BaseController
{
      
   
	public function update(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		 
				
				
					$data = array();
					
					
					
					if(!empty($input['productId'])){
						$data['store_id'] = $input['productId'];     
					}
				
					
				
					
						if(!empty($input['userId'])){
						$data['user_id'] = $input['userId'];     
					}
					
					
				   
						   $requestModel = model('App\Models\StoreRecentModel');
						   
						   
			                $record = $requestModel->withDeleted()->where('user_id',$input['userId'])->where('store_id', $input['productId'])->find();
			                
			                if(empty($record)){
			                    
			                     if(!empty($input['id'])){
        							   $requestModel->update($input['id'], $data);
        							   $data['id'] = strval($input['id']);
    						   }else{
    							   
    							   $insert_id = $requestModel->insert($data);
    							   $data['id'] = strval($insert_id);
    						   }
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
	        $userId = $this->request->getVar('userId');


			$requestModel = model('App\Models\StoreRecentModel');
			$list = $requestModel->getList($limit,$offset,$userId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}

	public function delete(){
		if($this->checkRequestMethod(BaseController::REQ_GET) && !empty($this->request->getVar('id'))){
			$id  = $this->request->getVar('id');

			$requestModel = model('App\Models\StoreRecentModel');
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
	
	
	public function deleteWishlist(){
		if($this->checkRequestMethod(BaseController::REQ_GET) && !empty($this->request->getVar('productId'))){
			$userId = $this->request->getVar('userId');
			$productId  = $this->request->getVar('productId');

			$requestModel = model('App\Models\StoreRecentModel');
			$record = $requestModel->withDeleted()->where('user_id', $userId)->where('product_id', $productId)->find();
			if(!empty($record)){
			   
				$requestModel->delete($record[0]['id']);
				return $this->publisResult(true,null,BaseController::RECORD_DELETED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_NO_CONTENT,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
}
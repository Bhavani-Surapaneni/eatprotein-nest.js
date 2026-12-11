<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class PriceShare extends BaseController
{
      
   
	public function update(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

				
				
					$data = array();
				
					
						if(!empty($input['appAmount'])){
						$data['app_amount'] = $input['appAmount'];     
					}
					
						if(!empty($input['customerCashback'])){
						$data['customer_cashback'] = $input['customerCashback'];     
					}
				
					
						if(!empty($input['referrerBonus'])){
						$data['referrer_bonus'] = $input['referrerBbonus'];     
					}
				   
				   
				   	if(!empty($input['deliveryCharge'])){
						$data['delivery_charge'] = $input['deliveryCharge'];     
					}
					
					
					if(!empty($input['bagCharge'])){
						$data['bag_charge'] = $input['bagCharge'];     
					}
					
					if(!empty($input['offer'])){
						$data['offer'] = $input['offer'];     
					}
					
				   
						   $requestModel = model('App\Models\PriceShareModel');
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

	
			$requestModel = model('App\Models\PriceShareModel');
			$list = $requestModel->getServiceList($limit,$offset);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		
	public function config(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
			$requestModel = model('App\Models\PriceShareModel');
			$list = $requestModel->config();
		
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
		if($this->checkRequestMethod(BaseController::REQ_DELETE) && !empty($this->request->getVar('id'))){
			$id  = $this->request->getVar('id');

			$requestModel = model('App\Models\PriceShareModel');
			$record = $requestModel->withDeleted()->find($id);
			if(!empty($record)){
				
				$data = array();
				$data['status'] ='DISABLED';
				$requestModel->update($id, $data);

				$requestModel->delete($id);
				return $this->publisResult(true,null,BaseController::RECORD_DELETED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_NO_CONTENT,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}

}
<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class AppVersion extends BaseController
{
      
   
	public function update(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);


					$data = array();
					if(!empty($input['aev'])){
						$data['android_employee_version'] = $input['aev'];     
					}
					
					if(!empty($input['av'])){
						$data['android_version'] = $input['av'];     
					}
					
					if(!empty($input['iev'])){
						$data['ios_employee_version'] = $input['iev'];     
					}
					
					if(!empty($input['iv'])){
						$data['ios_version'] = $input['iv'];     
					}
				
						   $requestModel = model('App\Models\AppVersionModel');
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
	
	public function appVersionInfo()
	{
	    
	    if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		    $requestModel = model('App\Models\AppVersionModel');
			$list = $requestModel->getAppVersionInfo();
		    return $this->publisResult(true,$list,'Records Retrived Successfully',BaseController::HTTP_OK,BaseController::HTTP_OK); 
		
		} else{
	        
            return	$this->publisResult(false,null,'Required Params not exist in Request',BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
 
	}
	

}
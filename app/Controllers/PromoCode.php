<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;
use App\Libraries\Ciqrcode;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
use CodeIgniter\I18n\Time;


use function bin2hex;
use function file_exists;
use function mkdir;

 //'latitude','longitude','radius'
class PromoCode extends BaseController
{
      
//   'store_id','name', 'code', 'offer_percentage','max_limit','unique_user', 'limit_apply', 'limit_count','used_count','start_date','end_date','days_limit','latitude','longitude','radius','min_order_value','number_of_claims'



public function update(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		  // if(empty($input['id'])){

    				// $errors = $this->validateRequest($input,'banner');
    				// if(!empty($errors)){
    				//  return   $this->publisResult(false,$errors,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_METHOD_NOT_ALLOWED,BaseController::HTTP_METHOD_NOT_ALLOWED);
    				// }
    		  // }
				
				
					$data = array();
					
						if(!empty($input['uniqueUser'])){
						$data['unique_user'] = $input['uniqueUser'];     
					}
					
						if(!empty($input['type'])){
						$data['type'] = $input['type'];     
					}
					
						if(!empty($input['limitApply'])){
						$data['limit_apply'] = $input['limitApply'];     
					}
					
						if(!empty($input['terms'])){
						$data['terms'] = $input['terms'];     
					}
					
						if(!empty($input['limitCount'])){
						$data['limit_count'] = $input['limitCount'];     
					}
						if(!empty($input['maxLimit'])){
						$data['max_limit'] = $input['maxLimit'];     
					}
						if(!empty($input['startDate'])){
						$data['start_date'] = $input['startDate'];     
					}
					
						if(!empty($input['endDate'])){
						$data['end_date'] = $input['endDate'];     
					}
						if(!empty($input['daysLimit'])){
						$data['days_limit'] = $input['daysLimit'];     
					}
						if(!empty($input['latitude'])){
						$data['latitude'] = $input['latitude'];     
					}
						if(!empty($input['longitude'])){
						$data['longitude'] = $input['longitude'];     
					}
					
						if(!empty($input['radius'])){
						$data['radius'] = $input['radius'];     
					}
					
						if(!empty($input['minOrderValue'])){
						$data['min_order_value'] = $input['minOrderValue'];     
					}
					
						if(!empty($input['claims'])){
						$data['number_of_claims'] = $input['claims'];     
					}
					if(!empty($input['name'])){
						$data['name'] = $input['name'];     
					}

					if(!empty($input['storeId'])){
						$data['store_id'] = $input['storeId'];     
					}
					
					if(!empty($input['code'])){
						$data['code'] = $input['code'];     
					}
						if(!empty($input['location'])){
						$data['location'] = $input['location'];     
					}
			
					
					if(!empty($input['offerPercentage'])){
						$data['offer_percentage'] = $input['offerPercentage'];     
					}
				
					
					if(!empty($input['maxLimit'])){
						$data['max_limit'] = $input['maxLimit'];     
					}
						if(!empty($input['description'])){
						$data['description'] = $input['description'];     
					}
				   
						   $requestModel = model('App\Models\PromoCodeModel');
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

	public function delete(){
		if($this->checkRequestMethod(BaseController::REQ_DELETE) && !empty($this->request->getVar('id'))){
			$id  = $this->request->getVar('id');

			$requestModel = model('App\Models\PromoCodeModel');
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
	

 	public function config(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		$id = $this->request->getVar('id'); 
	
			$requestModel = model('App\Models\PromoCodeModel');
			$list = $requestModel->config($id);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
// 	public function update()
//     {
        
//         	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
        	    
//         	     $input = json_decode($this->request->getBody(), true);
        
//                          $promoData = array();
                         
//                         if(!empty($input['storeId'])){
//     						$promoData['store_id'] = $input['storeId'];     
//     					}
    					
    					
//     					if(!empty($input['name'])){
//     						$promoData['name'] = $input['name'];     
//     					}
    					
//     					if(!empty($input['code'])){
//     					  $promoData['code'] = $input['code'];
//     					}
    					
//     					if(!empty($input['offerPercentage'])){
//     						$promoData['offer_percentage'] = $input['offerPercentage'];     
//     					}
    				
    					
//     					if(!empty($input['uniqueUser'])){
//     						$promoData['unique_user'] = $input['uniqueUser'];     
//     					}
    					
//     					if(!empty($input['limitApply'])){
//     						$promoData['limit_apply'] = $input['limitApply'];     
//     					}
    					
//     					if(!empty($input['limitCount'])){
//     						$promoData['limit_count'] = $input['limitCount'];     
//     					}
    					
//     					if(!empty($input['usedCount'])){
//     						$promoData['used_count'] = $input['usedCount'];     
//     					}

//     					if(!empty($input['startDate'])){
//     						$promoData['start_date'] = $input['startDate'];     
//     					}
    					
//     					if(!empty($input['endDate'])){
//     						$promoData['end_date'] = $input['endDate'];     
//     					}
    					
//     					if(!empty($input['daysLimit'])){
//     						$promoData['days_limit'] = $input['daysLimit'];     
//     					}
    					
    	
    				
    					
//                       $requestModel = model('App\Models\PromoCodeModel');
//                             if(!empty($input['id'])){
// 							   $requestModel->update($input['id'], $promoData);
// 							   $data['id'] = $input['id'];
// 						   }else{
						       
// 						 $iID = $requestModel->insert($promoData); 
// 						 $data['id'] = $iID;
// 						   }
                       
      
                
        
//           return $this->publisResult(true,"Success",BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
//         	}else{
//         	     return	$this->publisResult(false,"No Data",BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
//         	}
        
        
//     }
    
    
    	public function list(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $type = $this->request->getVar('type');

	
			$requestModel = model('App\Models\PromoCodeModel');
			$list = $requestModel->getList($limit,$offset,$type);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}

// 	public function delete(){
// 		if($this->checkRequestMethod(BaseController::REQ_GET) && !empty($this->request->getVar('id'))){
// 			$id  = $this->request->getVar('id');

// 			$requestModel = model('App\Models\PromoCodeModel');
// 			$record = $requestModel->withDeleted()->find($id);
// 			if(!empty($record)){
				

// 				$requestModel->delete($id);
// 				return $this->publisResult(true,null,BaseController::RECORD_DELETED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
// 			}else{
// 				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_NO_CONTENT,BaseController::HTTP_NO_CONTENT);	 
// 			}
// 		} else{
	        
//             return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
// 	    }
// 	}
	
	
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
            
            $imagePath = 'images/promocodes/';
            $img = $this->request->getFile('file')->store($imagePath, $id.'.jpg');;

            $data = [
               'image_path' =>  'api/writable/uploads/'.$img  
            ];
            
           $requestModel = model('App\Models\PromoCodeModel');
    
            $result = $requestModel->update($id, $data);
           	return $this->publisResult(true,$result,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
        }
    }
    
    public function listByStore(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $type = $this->request->getVar('type');
	        $storeId = $this->request->getVar('storeId');

	
			$requestModel = model('App\Models\PromoCodeModel');
			$list = $requestModel->getListByStore($limit,$offset,$type,$storeId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}

}
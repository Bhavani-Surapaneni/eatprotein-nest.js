<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class Tag extends BaseController
{
      
   
	public function update(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		  // if(empty($input['id'])){

    				// $errors = $this->validateRequest($input,'serviceCat');
    				// if(!empty($errors)){
    				//  return   $this->publisResult(false,$errors,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_METHOD_NOT_ALLOWED,BaseController::HTTP_METHOD_NOT_ALLOWED);
    				// }
    		  // }
				
				
					$data = array();
					if(!empty($input['name'])){
						$data['name'] = $input['name'];     
					}
					
					
					if(!empty($input['sort_order'])){
						$data['sort_order'] = $input['sort_order'];     
					}
					
						if(!empty($input['type'])){
						$data['type'] = $input['type'];     
					}
					
					
						if(!empty($input['status'])){
						$data['status'] = $input['status'];     
					}
				   
						   $requestModel = model('App\Models\TagModel');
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
	
		public function updateOrder(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

                
                 $requestModel = model('App\Models\TagModel');
				 $requestModel->updateBatch($input, 'id');
				 return $this->publisResult(true,$input,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			
    		  
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	public function list(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $status = $this->request->getVar('status');
	        $type = $this->request->getVar('type');
	        $sCatId = $this->request->getVar('sCatId'); // Store Cat ID

	
			$requestModel = model('App\Models\TagModel');
			$list = $requestModel->getServiceList($limit,$offset,$status,$sCatId,$type);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
	
	public function productTags(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $productId = $this->request->getVar('productId'); // Store Cat ID

	
			$requestModel = model('App\Models\TagModel');
			$list = $requestModel->getProductTags($productId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function categoryTags(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $categoryId = $this->request->getVar('categoryId'); // Store Cat ID

	
			$requestModel = model('App\Models\TagModel');
			$list = $requestModel->getCategoryTags($categoryId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function storeTags(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $storeId = $this->request->getVar('storeId'); // Store Cat ID

	
			$requestModel = model('App\Models\TagModel');
			$list = $requestModel->getStoreTags($storeId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
			public function updateStoreTags(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		 
				
					$data = array();
					
					if(!empty($input['storeId'])){
						$data['store_id'] = $input['storeId'];     
					}
					
					
						if(!empty($input['tagIds'])){
            					   
                                  
                                  // fetch Prices from product_price table
                                  $priceRequestModel = model('App\Models\StoreTagModel');
                                   $priceRequestModel->where('store_id', $input['storeId'])->delete();
            					   $storeIds = explode( ',' , $input['tagIds']);
            				            foreach($storeIds as $storeId){
            					                
            					                $pData = array();
            					                $pData['tag_id'] = $storeId;
            					                $pData['store_id'] = $input['storeId'];
                                                $insert_id = $priceRequestModel->insert($pData);
            					       }	
            					}
				
	
   
					return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
	
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	
		public function clearStoreTags(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		 
				
					$data = array();
					
					if(!empty($input['storeId'])){
						$data['store_id'] = $input['storeId'];     
					}
					
			   $priceRequestModel = model('App\Models\StoreTagModel');
               $priceRequestModel->where('store_id', $input['storeId'])->delete();
   
					return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
	
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	
		public function activeList(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');

	
			$requestModel = model('App\Models\TagModel');
			$list = $requestModel->activeList($limit,$offset);
		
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

			$requestModel = model('App\Models\TagModel');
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
            
            $imagePath = 'images/tag/';
            $img = $this->request->getFile('file')->store($imagePath, $id.'.png');;

            $data = [
               'image_path' =>  'api/writable/uploads/'.$img  
            ];
            
           $requestModel = model('App\Models\TagModel');
    
            $result = $requestModel->update($id, $data);
           	return $this->publisResult(true,$result,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
        }
    }

}
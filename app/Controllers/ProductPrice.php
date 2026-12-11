<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class ProductPrice extends BaseController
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
					if(!empty($input['productId'])){
						$data['product_id'] = $input['productId'];     
					}
					
					
					if(!empty($input['gsp_percentage'])){
						$data['gsp_percentage'] = $input['gsp_percentage'];     
					}
					
					if(!empty($input['storeId'])){
						$data['store_id'] = $input['storeId'];     
					}
					
					if(!empty($input['price'])){
						$data['price'] = $input['price'];     
					}
					
					if(!empty($input['quantity'])){
						$data['quantity'] = $input['quantity'];     
					}
					
					if(!empty($input['measure'])){
						$data['measure'] = $input['measure'];     
					}
					
					if(!empty($input['qty'])){
						$data['qty'] = $input['qty'];     
					}
					
					if(!empty($input['offer'])){
						$data['offer'] = $input['offer'];   
						
						 $percentInDecimal = $input['offer'] / 100;
                          $percent = $percentInDecimal * $input['price'];
                          $data['offer_price']  = $data['price'] - round($percent,0,PHP_ROUND_HALF_UP);
					}else{
					    	$data['offer'] = 0;   
                          $data['offer_price']  = 0;
					}
					
					if(!empty($input['c_gst'])){
						$data['c_gst'] = $input['c_gst'];     
					}else{
					    $data['c_gst'] = 0;
					}
					
					if(!empty($input['s_gst'])){
						$data['s_gst'] = $input['s_gst'];     
					}else{
					    $data['s_gst'] = 0;
					}
				
					if(!empty($input['minQnty'])){
						$data['min_quantity'] = $input['minQnty'];     
					}
					
						if(!empty($input['maxQnty'])){
						$data['max_quantity'] = $input['maxQnty'];     
					}
					
						if(!empty($input['minMeasure'])){
						$data['min_measure'] = $input['minMeasure'];     
					}
					
						if(!empty($input['maxMeasure'])){
						$data['max_measure'] = $input['maxMeasure'];     
					}
					
						if(!empty($input['status'])){
						$data['status'] = $input['status'];     
					}
					
					if(!empty($input['purchase_price'])){
						$data['purchase_price'] = $input['purchase_price'];     
					}
					
					if(!empty($input['mrp'])){
						$data['mrp'] = $input['mrp'];     
					}
				   
					$requestModel = model('App\Models\PriceModel');
					if(!empty($input['id'])){
					   $requestModel->update($input['id'], $data);
					   $data['id'] = $input['id'];
					}else{
							   
					 $insert_id = $requestModel->insert($data);
					 $data['id'] = $insert_id;
					}
						   
					if(!empty($input['storeId'])){
					$this->updateStoreMaxMin($input['storeId']);   
					}	   
						   
   
				return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			
    		    
    		    
			
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	 public function updateStoreMaxMin($storeId){
	     
	      $db = \Config\Database::connect();

          $builder = $db->table('store s');
       
       $sql="UPDATE store SET max_offer = ( SELECT MAX(offer) FROM product_price WHERE store_id =$storeId),min_price = ( SELECT MIN(price) FROM product_price WHERE store_id =$storeId),max_price=( SELECT MAX(price) FROM product_price WHERE store_id =$storeId) where id=$storeId";
        
      $db->query($sql);
       
       
       
   }
	
	public function list(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit')??100; 
			$offset = $this->request->getVar('offset')??0;
	        $status = $this->request->getVar('status');
	        $productId = $this->request->getVar('productId');
            $storeId = $this->request->getVar('storeId');
	        
			$requestModel = model('App\Models\PriceModel');
			$list = $requestModel->getList($limit,$offset,$productId,$storeId);
		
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

			$requestModel = model('App\Models\PriceModel');
			$record = $requestModel->withDeleted()->find($id);
			if(!empty($record)){
				
				// $data = array();
				// $data['status'] ='NO';
				// $requestModel->update($id, $data);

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
            
            $imagePath = 'images/product/';
            $img = $this->request->getFile('file')->store($imagePath, $id.'.jpg');;

            $data = [
               'image_path' => 'api/writable/uploads/'.$img  
            ];
            
           $requestModel = model('App\Models\PriceModel');
    
            $result = $requestModel->update($id, $data);
           	return $this->publisResult(true,$result,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
        }
    }
    
    public function setStatus(){
		if($this->checkRequestMethod(BaseController::REQ_GET) && !empty($this->request->getVar('id'))){
			$id  = $this->request->getVar('id');
			$status  = $this->request->getVar('status');

			$requestModel = model('App\Models\PriceModel');
			$result = $requestModel->setStatus($id, $status);
			
			
			return $this->publisResult(true,null,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
		
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}

}
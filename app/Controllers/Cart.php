<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class Cart extends BaseController
{
      
   
	public function update(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		 
				
				
					$data = array();
					if(!empty($input['storeid'])){
						$data['store_id'] = $input['storeid'];     
					}
					
					
					if(!empty($input['productId'])){
						$data['product_id'] = $input['productId'];     
					}
				
					
						if(!empty($input['priceId'])){
						$data['price_id'] = $input['priceId'];     
					}
					
						if(!empty($input['userId'])){
						$data['user_id'] = $input['userId'];     
					}
					
						if(!empty($input['quantity'])){
						$data['quantity'] = $input['quantity'];     
					}
					
					if(!empty($input['slotDate'])){
						$data['selected_date'] = $input['slotDate'];     
					}
					
					if(!empty($input['slot'])){
						$data['selected_slot'] = $input['slot'];     
					}
					
					
				   
			   $requestModel = model('App\Models\CartModel');
		 	   $exist = $requestModel->where('product_id', $input['productId'])->where('price_id', $input['priceId'])->where('user_id', $input['userId'])->first();
			   
						   
						   if(!empty($exist)){
							   $requestModel->update($exist['id'], $data);
							   $data['id'] = strval($exist['id']);
							   $data['itemTotal'] = $requestModel->getItem($exist['id']);
						   }else{
							   
							   $insert_id = $requestModel->insert($data);
							   $data['id'] = strval($insert_id);
							    $data['itemTotal'] = $requestModel->getItem($insert_id);
						   }
   
						   return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			
    		    
    		    
			
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	public function	getPackageCharges() {
	    
	    	if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $userId = $this->request->getVar('userId');
	        $storeId = $this->request->getVar('storeId');
	        $couponId = $this->request->getVar('couponId');
	        $couponType = $this->request->getVar('couponType');


			$requestModel = model('App\Models\CartModel');
			$list = $requestModel->getPackageCharges($userId,$storeId,$couponId,$couponType);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	    
	}
	public function list(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $userId = $this->request->getVar('userId');


			$requestModel = model('App\Models\CartModel');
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
	
	
	public function cartCount(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $userId = $this->request->getVar('userId');
	        $storeId = $this->request->getVar('storeId')??"";


			$requestModel = model('App\Models\CartModel');
			$list = $requestModel->getCount($userId);
			$price = $requestModel->getCartTotalWithoutCoupon($userId,"","",$storeId);
			$stores = $requestModel->getStoreCount($userId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,array("count"=>$list,"price"=>$price,"stores"=>$stores),BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function cartCountStore(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $userId = $this->request->getVar('userId');

           
			$requestModel = model('App\Models\CartModel');
			$list = $requestModel->getStoreCount($userId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function cartTotal(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $userId = $this->request->getVar('userId');


			$requestModel = model('App\Models\CartModel');
			$list = $requestModel->getCartTotal($userId);
			
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function cartTotalWithoutCoupon(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
	
	        $userId = $this->request->getVar('userId');
	        $cId = $this->request->getVar('cId');
	        $cType = $this->request->getVar('cType');
	        $storeId = $this->request->getVar('storeId');


			$requestModel = model('App\Models\CartModel');
			$list = $requestModel->getCartTotalWithoutCoupon($userId,$cId,$cType,$storeId);
			
	//	log_message('error', $list->actualDeliveryCharge);
	//	$list->deliveryCharge ='999';
			
			if(!empty($list) && !empty($list->totalItems)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function refBonus(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
$id  = $this->request->getVar('id');

			$requestModel = model('App\Models\CartModel');
			$list = $requestModel->getRefUser($id);
		
		//	if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
		//	}else{
		//		return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
		//	}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
	public function couponList(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $userId = $this->request->getVar('userId');


			$requestModel = model('App\Models\CartModel');
			$list = $requestModel->getCouponList($limit,$offset,$userId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function promoCodeList(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
			$storeId = $this->request->getVar('storeId')??"";
	        $userId = $this->request->getVar('userId')??"";
	        $location = $this->request->getVar('location')??"";


			$requestModel = model('App\Models\CartModel');
			$list = $requestModel->getPromoCodeList($userId,$storeId,$location);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function checkPromoCode(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
			$code = $this->request->getVar('code');
	        $userId = $this->request->getVar('userId');


			$requestModel = model('App\Models\CartModel');
			$list = $requestModel->getPromoCode($code,$userId);
		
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

			$requestModel = model('App\Models\CartModel');
			$record = $requestModel->withDeleted()->find($id);
			if(!empty($record)){
				
				$requestModel->delete($id);
				return $this->publisResult(true,"Cart item deleted success.",BaseController::RECORD_DELETED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,"Error in deletng cart item.",BaseController::NO_RECORDS,BaseController::HTTP_NO_CONTENT,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,"Required fields are missing in Request.",BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function clearUserCart(){
	    
	    
		if($this->checkRequestMethod(BaseController::REQ_GET) && !empty($this->request->getVar('userId'))){
			$userId  = $this->request->getVar('userId');
			$requestModel = model('App\Models\CartModel');
				
			$requestModel->where("user_id",$userId)->delete();
			return $this->publisResult(true,"Cart item deleted success.",BaseController::RECORD_DELETED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			
		} else{
	        
            return	$this->publisResult(false,"Required fields are missing in Request.",BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function getDeliveryCharges(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
			$storeId = $this->request->getVar('storeId');
	        $del_lat = $this->request->getVar('delLat');
	        $del_lon = $this->request->getVar('delLon');


// 			$requestModel = model('App\Models\CartModel');
// 			$list = $requestModel->getDeliveryCharges($storeId,$del_lat,$del_lon);
		
// 			if(!empty($list)){
			 
// 				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
// 			}else{
// 				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
// 			}
// 		} else{
	        
//             return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
// 	    }
	}
	
	}
	
}
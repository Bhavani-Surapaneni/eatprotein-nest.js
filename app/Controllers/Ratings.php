<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class Ratings extends BaseController
{
    
   
	public function updateProductRating(){
	
    	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
        	     $input = json_decode($this->request->getBody(), true);
        	     $data = array();
        	     
					if(!empty($input['storeId'])){
						$data['store_id'] = $input['storeId'];     
					}
					
					if(!empty($input['orderId'])){
						$data['order_id'] = $input['orderId'];     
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
					
					if(!empty($input['rating'])){
						$data['rating'] = $input['rating'];     
					}
					
			$requestModel = model('App\Models\ProductRatingModel');
			
		    if(!empty($input['userId']) && !empty($input['orderId']) && !empty($input['productId'])){
				$record = $requestModel->where('user_id',$input['userId'])->where('order_id',$input['orderId'])->where('product_id',$input['productId'])->where('price_id',$input['priceId'])->first();
				//	print_r($record);
					if(!empty($record)){
					     $requestModel->update($record['id'], $data);
					     $data['id'] = $record['id'];   
					     $this->updateProductAvgRating($input);
        		         return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
					}else{
					    $insert_id = $requestModel->insert($data);
            			$data['id'] = $insert_id;
            			  $this->updateProductAvgRating($input);
            			return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
					}
				}else{
				 $insert_id = $requestModel->insert($data);
        			$data['id'] = $insert_id;
        			  $this->updateProductAvgRating($input);
        			return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);   
				}
	     
	    }else{
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
	function updateProductAvgRating($data){
	    $db = \Config\Database::connect();
	    
	    $productId =$data['productId'];
	    $priceId =$data['priceId'];
	    $storeId =$data['storeId'];

          $builder = $db->table('store_product s');
       
      $sql="UPDATE store_product SET avg_rating = (SELECT AVG(rating) FROM product_rating WHERE product_id=$productId and price_id=$priceId and store_id=$storeId) where store_id=$storeId AND product_id=$productId";
        
      $db->query($sql);
	}
	
	function updateStoreAvgRating($data){
	    $db = \Config\Database::connect();
       $storeId= $data['storeId'] ??0;
          $builder = $db->table('store s');
       
      $sql="UPDATE store SET avg_rating = ( SELECT AVG(store_rating) FROM order_rating WHERE store_id =$storeId) where id=$storeId";
        
      $db->query($sql);
	}
	
	function updateDeliveryBoyAvgRating($data){
	    $db = \Config\Database::connect();
         $dbId= $data['dbId'] ??0;
       $builder = $db->table('user s');
       
      $sql="UPDATE user SET db_rating = ( SELECT AVG(db_rating) FROM `order_rating` WHERE db_id =$dbId) where id=$dbId";
        
      $db->query($sql);
	}
	
	
	public function updateOrderRating(){
	
    	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
        	     $input = json_decode($this->request->getBody(), true);
        	     $data = array();
        	     
					if(!empty($input['storeId'])){
						$data['store_id'] = $input['storeId'];     
					}
					
					if(!empty($input['orderId'])){
						$data['order_id'] = $input['orderId'];     
					}
					
						if(!empty($input['dbId'])){
						$data['db_id'] = $input['dbId'];     
					}
					
					
					if(!empty($input['userId'])){
						$data['user_id'] = $input['userId'];     
					}
					
					if(!empty($input['dbRating'])){
						$data['db_rating'] = $input['dbRating'];     
					}
					
					if(!empty($input['storeRating'])){
						$data['store_rating'] = $input['storeRating'];     
					}
					
					
					if(!empty($input['comments'])){
						$data['comments'] = $input['comments'];     
					}
					
					
			   $requestModel = model('App\Models\OrderRatingModel');
			
				if(!empty($input['userId']) && !empty($input['orderId'])){
					$record = $requestModel->where('user_id',$input['userId'])->where('order_id',$input['orderId'])->first();
				//	print_r($record);
					if(!empty($record)){
					     $requestModel->update($record['id'], $data);
					     $data['id'] = $record['id'];   
					     $this->updateStoreAvgRating($input);
					     $this->updateDeliveryBoyAvgRating($input);
        		    	return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
					}else{
					    $insert_id = $requestModel->insert($data);
            			$data['id'] = $insert_id;
            			$this->updateStoreAvgRating($input);
					    $this->updateDeliveryBoyAvgRating($input);
            			return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
					}
				}else{
				   $insert_id = $requestModel->insert($data);
        			$data['id'] = $insert_id;
        			$this->updateStoreAvgRating($input);
					$this->updateDeliveryBoyAvgRating($input);
        			return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);   
				}
			
			
	     
	    }else{
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
}
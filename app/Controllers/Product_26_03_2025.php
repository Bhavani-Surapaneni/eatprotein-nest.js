<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class Product extends BaseController
{
     function updateProductInfo($input){
          	$data = array();
					if(!empty($input['name'])){
						$data['product_name'] = $input['name'];     
					}
					
					if(!empty($input['categoryId'])){
						$data['category_id'] = $input['categoryId'];     
					}
					
					if(!empty($input['subCategoryId'])){
						$data['subcategory_id'] = $input['subCategoryId'];     
					}
					
						if(!empty($input['description'])){
						$data['description'] = $input['description'];     
					}
					
					
					if(!empty($input['cal_grm'])){
						$data['cal_grm'] = $input['cal_grm'];     
					}else{
					    $data['cal_grm'] = "0";
					}
					
					if(!empty($input['cal_percent'])){
						$data['cal_percent'] = $input['cal_percent'];     
					}else{
					    $data['cal_percent'] = "0";
					}
					
					if(!empty($input['fat_grm'])){
						$data['fat_grm'] = $input['fat_grm'];     
					}else{
					    $data['fat_grm'] = "0";
					}
					
					if(!empty($input['fat_percent'])){
						$data['fat_percent'] = $input['fat_percent'];     
					}else{
					    $data['fat_percent'] = "0";
					}
					
					if(!empty($input['carbs_grm'])){
						$data['carbs_grm'] = $input['carbs_grm'];     
					}else{
					    $data['carbs_grm'] = "0";
					}
					
					if(!empty($input['carbs_percent'])){
						$data['carbs_percent'] = $input['carbs_percent'];     
					}else{
					    $data['carbs_percent'] = "0";
					}
					
				   if(!empty($input['protein_grm'])){
						$data['protein_grm'] = $input['protein_grm'];     
					}else{
					    $data['protein_grm'] = "0";
					}
				   
				    if(!empty($input['protein_percent'])){
						$data['protein_percent'] = $input['protein_percent'];     
					}else{
					    $data['protein_percent'] = "0";
					}
				   
				    if(!empty($input['summary'])){
						$data['summary'] = $input['summary'];     
					}
				   
				   
				    if(!empty($input['created_by'])){
						$data['created_by'] = $input['created_by'];     
					}
				   
						   $requestModel = model('App\Models\ProductModel');
						   if(!empty($input['id'])){
							   $requestModel->update($input['id'], $data);
							   $data['id'] = $input['id'];
						   }else{
							   
							   $insert_id = $requestModel->insert($data);
							   $data['id'] = $insert_id;
							   
						   return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
						   }
   
						   return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
      }
   
	public function update(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
	     if(!empty($input['id'])){
	         
	         $this->updateProductInfo($input);
	         
	     }else{
	          $errors = $this->validateRequest($input,'productRules');
	          if(empty($errors)){
	             $this->updateProductInfo($input);  
	          }else{
	               return	$this->publisResult(false,$errors,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
	          }
	     }
	    

	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	
	
	
	public function list(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
			$catId = $this->request->getVar('categoryId');
			$subCategoryId = $this->request->getVar('subCategoryId');
			$keyword = $this->request->getVar('keyword') ?? "";
	       
			$requestModel = model('App\Models\ProductModel');
			$itemsCount = $requestModel->getItemsCount($limit,$offset,$catId,$subCategoryId,$keyword);
			$list = $requestModel->getList($limit,$offset,$catId,$subCategoryId);
		
			if(!empty($list)){
			 
		    	return $this->publisResultList(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK,$itemsCount);
			}else{
				return $this->publisResultList(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT,$itemsCount);	
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function updateProductStatus(){
	
	if($this->checkRequestMethod(BaseController::REQ_GET)){
	    
	     $input = json_decode($this->request->getBody(), true);

                 $status = $this->request->getVar('status');
            	 $storeId = $this->request->getVar('storeId');			
				
				
			
				$db = \Config\Database::connect();
                $sql="UPDATE store_product SET status = '$status' , product_availability = '$status' where store_id = $storeId";
                    $db->query($sql);
   
				return $this->publisResult(true,"Success",BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			
    		    
    		    
			
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function count(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		$catId = $this->request->getVar('categoryId')??"";
			$requestModel = model('App\Models\ProductModel');
			$list = $requestModel->getCount($catId);
		
		//	if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
		//	}else{
		//		return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
		//	}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	

	
		public function productInfo(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
            $productId = $this->request->getVar('id');
     
			$requestModel = model('App\Models\ProductModel');
			
		//	echo $productId." -p-- ".$userId;
			$list = $requestModel->getProductInfo($productId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
//   $priceRequestModel = model('App\Models\ProductTagModel');
//   $priceRequestModel->where('product_id', $input['productId'])->delete();
	
	public function deleteTags(){
		if($this->checkRequestMethod(BaseController::REQ_GET) && !empty($this->request->getVar('productId'))){
			$id  = $this->request->getVar('productId');

			$requestPriceModel = model('App\Models\ProductTagModel');
            $requestPriceModel->where('product_id', $id)->delete();
            return $this->publisResult(true,null,BaseController::RECORD_DELETED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function delete(){
		if($this->checkRequestMethod(BaseController::REQ_DELETE) && !empty($this->request->getVar('id'))){
			$id  = $this->request->getVar('id');

			$requestModel = model('App\Models\ProductModel');
			$record = $requestModel->withDeleted()->find($id);
			if(!empty($record)){
				
				$requestPriceModel = model('App\Models\PriceModel');
            	$requestPriceModel->where('product_id', $id)->delete();
            	

				$requestModel->delete($id);
				return $this->publisResult(true,null,BaseController::RECORD_DELETED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_NO_CONTENT,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function imageDelete(){

		if($this->checkRequestMethod(BaseController::REQ_DELETE)){
			
		
            $id = $this->request->getVar('id');
     
			$requestModel = model('App\Models\ProductImageModel');
				$record = $requestModel->withDeleted()->find($id);
			if(!empty($record)){
			   unlink(FCPATH.$record['image_path']);
			    	$requestModel->where('id', $id)->delete();
        	        $requestModel->delete($id);
			}
		
			
			return $this->publisResult(true,$record,BaseController::RECORD_DELETED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
		
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function productImages(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
            $productId = $this->request->getVar('id');
     
			$requestModel = model('App\Models\ProductImageModel');
			
		//	echo $productId." -p-- ".$userId;
			$list = $requestModel->getList($productId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function updateTags(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		 
				
					$data = array();
				// 	if(!empty($input['tagId'])){
				// 		$data['tag_id'] = $input['tagId'];     
				// 	}
					
					
					if(!empty($input['productId'])){
						$data['product_id'] = $input['productId'];     
					}
					
				// 	if(!empty($input['storeId'])){
				// 		$data['store_id'] = $input['storeId'];     
				// 	}
					
					
						if(!empty($input['tagIds'])){
            					   
                                  
                                  // fetch Prices from product_price table
                                  $priceRequestModel = model('App\Models\ProductTagModel');
                                   $priceRequestModel->where('product_id', $input['productId'])->delete();
            					   $storeIds = explode( ',' , $input['tagIds']);
            				            foreach($storeIds as $storeId){
            					                
            					                $pData = array();
            					                $pData['tag_id'] = $storeId;
            					                $pData['product_id'] = $input['productId'];
                                                $insert_id = $priceRequestModel->insert($pData);
            					       }	
            					}
				
		
				//	$requestModel = model('App\Models\ProductTagModel');
					
				// 	if(!empty($input['id'])){
				// 			$requestModel->delete($input['id']);
				// 		 $data['productTagId'] = null;
				// 	  }else{
							   
				// 	    $insert_id = $requestModel->insert($data);
				// 	    $data['productTagId'] = $insert_id;
				// 		return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
				// 	}
   
					return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
	
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
		public function updateStoreProduct(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		  // if(empty($input['id'])){

    				// $errors = $this->validateRequest($input,'serviceCat');
    				// if(!empty($errors)){
    				//  return   $this->publisResult(false,$errors,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_METHOD_NOT_ALLOWED,BaseController::HTTP_METHOD_NOT_ALLOWED);
    				// }
    		  // }
				
				
					$data = array();
					if(!empty($input['storeId'])){
						$data['store_id'] = $input['storeId'];     
					}
					
					
					if(!empty($input['categoryId'])){
						$data['category_id'] = $input['categoryId'];     
					}
					
					if(!empty($input['productId'])){
						$data['product_id'] = $input['productId'];     
					}
				
					
						if(!empty($input['status'])){
						$data['status'] = $input['status'];     
					}
					
						if(!empty($input['status'])){
						$data['status'] = $input['status'];     
						$data['product_availability'] = $input['status'];     
					}
				   
						   $requestModel = model('App\Models\StoreProductModel');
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
	
	
	
		public function itemList(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $status = $this->request->getVar('status');
	        $sectionId = $this->request->getVar('sectionId');
	        $categoryId = $this->request->getVar('categoryId');
            $userId = $this->request->getVar('userId');
            $storeId = $this->request->getVar('storeId');
            $tagIds = $this->request->getVar('tagIds');
	        
			$requestModel = model('App\Models\ProductModel');
			$list = $requestModel->getProductList($limit,$offset,$sectionId,$categoryId,$userId,"NO",$storeId,$tagIds);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function storeProducts(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $sectionId = $this->request->getVar('categoryId');
	        $storeId = $this->request->getVar('storeId');

			$requestModel = model('App\Models\ProductModel');
			$list = $requestModel->storeProducts($sectionId,$storeId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function storeEnabledProducts(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $sectionId = $this->request->getVar('categoryId');
	        $storeId = $this->request->getVar('storeId');

			$requestModel = model('App\Models\ProductModel');
			$list = $requestModel->storeEnabledProducts($sectionId,$storeId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function storeProductList(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $sectionId = $this->request->getVar('categoryId');
	        $storeId = $this->request->getVar('storeId');

			$requestModel = model('App\Models\ProductModel');
			$list = $requestModel->storeProductList($sectionId,$storeId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function adminSearchList(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
			$catId = $this->request->getVar('categoryId');
			$subCategoryId = $this->request->getVar('subCategoryId');
	        $status = $this->request->getVar('status')??"";
	        $keyword = $this->request->getVar('keyword')??"";
            $userId = $this->request->getVar('userId');
            $storeId = $this->request->getVar('storeId');
	        
			$requestModel = model('App\Models\ProductModel');
			$itemsCount = $requestModel->getItemsCount($limit,$offset,$catId,$subCategoryId,$keyword);
		
			$list = $requestModel->adminSearchList($limit,$offset,$keyword,$userId,$storeId);
		
			if(!empty($list)){
			 
				return $this->publisResultList(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK,$itemsCount);
			}else{
					return $this->publisResultList(true,null,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK,$itemsCount);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function searchList(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
			$catId = $this->request->getVar('categoryId');
			$subCategoryId = $this->request->getVar('subCategoryId');
	        $status = $this->request->getVar('status')??"";
	        $keyword = $this->request->getVar('keyword')??"";
            $userId = $this->request->getVar('userId');
            $storeId = $this->request->getVar('storeId');
	        
			$requestModel = model('App\Models\ProductModel');
			$itemsCount = $requestModel->getItemsCount($limit,$offset,$catId,$subCategoryId,$keyword);
		
			$list = $requestModel->getSearchList($limit,$offset,$keyword,$userId,$storeId);
		
			if(!empty($list)){
			 
				return $this->publisResultList(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK,$itemsCount);
			}else{
					return $this->publisResultList(true,null,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK,$itemsCount);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function searchStoreList(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $keyword = $this->request->getVar('keyword');
	        $latitude = $this->request->getVar('latitude'); 
			$longitude = $this->request->getVar('longitude');
	        
			$requestModel = model('App\Models\ProductModel');
			$list = $requestModel->getSearchStoreList($keyword,$latitude,$longitude);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function productStoresByTags(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
            $userId = $this->request->getVar('userId');
            $storeId = $this->request->getVar('storeId');
            $tagId = $this->request->getVar('tagId');
             $latitude = $this->request->getVar('latitude'); 
			$longitude = $this->request->getVar('longitude');
           
	        
			$requestModel = model('App\Models\ProductModel');
			$list = $requestModel->productStoresByTags($limit,$offset,$userId,$storeId,$tagId,$latitude,$longitude);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
		public function imageUpload() { 
	    
        helper(['form', 'url']);
        
        $id  = $this->request->getVar('id');
        
       /* $input = $this->validate([
            'file' => [
                'uploaded[file]',
                'mime_in[file,image/jpg,image/jpeg,image/png]',
                'max_size[file,1024]',
            ]
        ]);
    
    
        if (!$input) {
           return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
        } else {*/
            
            $imagePath = 'images/product/';
            $img = $this->request->getFile('file')->store($imagePath, $id.'.jpg');;

            $data = [
               'image_path' =>  'api/writable/uploads/'.$img,
                'product_id' => $id
             
            ];
            
           $requestModel = model('App\Models\ProductImageModel');
    
            $result = $requestModel->insert($data);
            $resultData = $requestModel->find($result);
           	return $this->publisResult(true,$resultData,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
        }
	
	
		public function imageNxUpload() { 
	    
        helper(['form', 'url']);
        
        $id  = $this->request->getVar('id');
        
       /* $input = $this->validate([
            'file' => [
                'uploaded[file]',
                'mime_in[file,image/jpg,image/jpeg,image/png]',
                'max_size[file,1024]',
            ]
        ]);
    
    
        if (!$input) {
           return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
        } else {*/
            
            $imagePath = 'images/nxproduct/';
            $img = $this->request->getFile('file')->store($imagePath, $id.'.jpg');;

            $data = [
               'image_path' =>  'api/writable/uploads/'.$img  
            ];
            
           $requestModel = model('App\Models\ProductModel');
    
            $result = $requestModel->update($id, $data);
           	return $this->publisResult(true,$result,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
        }
   

}
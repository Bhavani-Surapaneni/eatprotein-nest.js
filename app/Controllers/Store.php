<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class Store extends BaseController
{
      
   
	public function update(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		 
				    //`id`, `name`, `city`, `address`, `latitude`, `longitude`, `contact_name`, `contact_one`, `contact_two`,


					$data = array();
					$udata = array();
					
    		    
					if(!empty($input['name'])){
						$data['name'] = $input['name'];     
					}
					if(!empty($input['storeType'])){
						$data['store_type'] = $input['storeType'];     
					}
					else{
					    $data['store_type'] = 'NEAR_BY';
					}
				
						if(!empty($input['city'])){
						$data['city'] = $input['city'];     
					}
					
						if(!empty($input['address'])){
						$data['address'] = $input['address'];     
					}
					
						if(!empty($input['latitude'])){
						$data['latitude'] = $input['latitude'];     
					}
					
					if(!empty($input['createdBy'])){
						$data['created_by'] = $input['createdBy'];     
					}
					
						if(!empty($input['longitude'])){
						$data['longitude'] = $input['longitude'];     
					}
					
						if(!empty($input['mail'])){
						$data['mail'] = $input['mail'];     
					}
					
						if(!empty($input['landmark'])){
						$data['landmark'] = $input['landmark'];  
						$data['location_name']= $input['landmark']; 
					}
					
					if(!empty($input['dCharge'])){ //|| $input['dCharge'] ==0
						$data['delivery_charge'] = $input['dCharge'];     
					}
					
						if(!empty($input['free_delivery_min'])){
						$data['free_delivery_min'] = $input['free_delivery_min'];     
					}
						
					if(!empty($input['carryBag'])){
						$data['carry_bag'] = $input['carryBag'];     
					}
					
					if(!empty($input['deliveryTime'])){
						$data['delivery_time'] = $input['deliveryTime'];     
					}
					
					if(!empty($input['gstNumber'])){
						$data['gst'] = $input['gstNumber'];     
					}
					
					if(!empty($input['fssai'])){
						$data['fssai'] = $input['fssai'];     
					}
					
					if(!empty($input['franchiseId'])){
						$data['franchise_id'] = $input['franchiseId'];     
					}
					
				
					if(!empty($input['radius'])){
						$data['radius'] = $input['radius'];     
					}
					
					if(!empty($input['sectionId'])){
						$data['section_id'] = $input['sectionId'];     
					}
					
					if(!empty($input['categoryId'])){
						$data['category_id'] = $input['categoryId'];     
					}
					
						if(!empty($input['cName'])){
						$data['contact_name'] = $input['cName'];  
						$udata['name'] = $input['cName'];
					}
					
						if(!empty($input['phoneOne'])){
						$data['contact_one'] = $input['phoneOne'];   
						$udata['phone'] = $input['phoneOne'];
						$udata['password'] = $input['phoneOne'];
					}
					
						if(!empty($input['phoneTwo'])){
						$data['contact_two'] = $input['phoneTwo'];     
					}
					
		        	if(!empty($input['status'])){
						$data['status'] = $input['status'];     
					}
					
						if(!empty($input['servingStatus'])){
						$data['serving_status'] = $input['servingStatus'];     
					}
					
					// Shop timings (HH:MM): subscription delivery slots must fall inside them.
					foreach(['openTime'=>'open_time','closeTime'=>'close_time'] as $key=>$column){
						if(!empty($input[$key]) && preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $input[$key])){
							$data[$column] = $input[$key];
						}
					}

					if(!empty($input['timeSlot'])){
						$data['time_slot'] = $input['timeSlot'];     
					}
					
					if(!empty($input['isVeg'])){
						$data['is_veg'] = $input['isVeg'];     
					}else{
					    $data['is_veg'] = 'YES';   
					}
					
					
					
						   $requestModel = model('App\Models\StoreModel');

						   // The mobile number is the owner's login: one store account per number.
						   if(!empty($input['phoneOne'])){
							   $db = \Config\Database::connect();
							   $phone = trim((string) $input['phoneOne']);
							   $ownId = !empty($input['id']) ? (int) $input['id'] : 0;
							   $store = $db->table('store')->select('id')->where('contact_one', $phone);
							   if($ownId){ $store->where('id !=', $ownId); }
							   $taken = $store->get()->getRow();
							   if(!$taken){
								   $login = $db->table('user')->select('id')->where('phone', $phone)->where('role_id', 4);
								   if($ownId){ $login->where('organization_id !=', $ownId); }
								   $taken = $login->get()->getRow();
							   }
							   if($taken){
								   return $this->publisResult(false,null,'Account already exists with this mobile number. Please sign in and update your store details.',BaseController::HTTP_CONFLICT,BaseController::HTTP_CONFLICT);
							   }
						   }

						   if(!empty($input['id'])){
							   $requestModel->update($input['id'], $data);
							   $data['id'] = $input['id'];
						   }else{
							   if(!empty($input['sectionId'])){
    							   $insert_id = $requestModel->insert($data);
    							   $data['id'] = $insert_id;
    							   
    							   $urequestModel = model('App\Models\UserModel');
    							   $udata['role_id'] = '4';
    							   $udata['organization_id'] = $insert_id;
    							   $urequestModel->insert($udata);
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
	        $status = $this->request->getVar('status');
	        $frId = $this->request->getVar('frId')??"";
	        $catId = $this->request->getVar('catId')??"";
	        $cityName = $this->request->getVar('cityName')??"";
	        $areaName = $this->request->getVar('area')??"";

			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getList($limit,$offset,$status,$frId,$catId,$cityName,$areaName);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
	
		public function info(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
	        $id = $this->request->getVar('id');

			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->find($id);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function nearByStore(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$latitude = $this->request->getVar('latitude'); 
			$longitude = $this->request->getVar('longitude');
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getNearbyStore($latitude,$longitude);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function nearbyStores(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$latitude = $this->request->getVar('latitude'); 
			$longitude = $this->request->getVar('longitude');
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
			$userId = $this->request->getVar('userId');
			$categoryId = $this->request->getVar('categoryId');
			$sectionId = $this->request->getVar('sectionId');
			$tags = $this->request->getVar('tags')??"";
			$foId = $this->request->getVar('foId')??"";
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getNearbyStores($latitude,$longitude,$limit,$offset,$userId,$categoryId,$sectionId,$tags,$foId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(false,array(),BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function storesByEmployee(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
			$empId = $this->request->getVar('empId');
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->storesByEmployee($empId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(false,array(),BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function storeCategories(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$categoryId = $this->request->getVar('categoryId');
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getStoreIds($categoryId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function nearbyStoresToprated(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$latitude = $this->request->getVar('latitude'); 
			$longitude = $this->request->getVar('longitude');
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
			$userId = $this->request->getVar('userId');
			$categoryId = $this->request->getVar('categoryId');
			$sectionId = $this->request->getVar('sectionId');
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getNearbyTopRated($latitude,$longitude,$limit,$offset,$userId,$categoryId,$sectionId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function getNearbyTopOfferStores(){
	    
	     log_message('error', 'OK I am coming here');

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$latitude = $this->request->getVar('latitude'); 
			$longitude = $this->request->getVar('longitude');
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
			$userId = $this->request->getVar('userId');
			$categoryId = $this->request->getVar('categoryId');
			$sectionId = $this->request->getVar('sectionId');
			
			log_message('error', "$latitude,$longitude,$limit,$offset,$userId,$categoryId,$sectionId");
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getNearbyTopOffer($latitude,$longitude,$limit,$offset,$userId,$categoryId,$sectionId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
	
		public function searchStores(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$latitude = $this->request->getVar('latitude'); 
			$longitude = $this->request->getVar('longitude');
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
			$userId = $this->request->getVar('userId');
			$keyword = $this->request->getVar('keyword');
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getSearchStores($latitude,$longitude,$limit,$offset,$userId,$keyword);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function searchStoresAdmin(){



		if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
			
		
			$keyword = $input['searchValue'];
			
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getAdminSearchStores($keyword);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function wishListStores(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
			$userId = $this->request->getVar('userId');
		
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getWishList($limit,$offset,$userId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function recentStores(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
			$userId = $this->request->getVar('userId');
		
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getRecentList($limit,$offset,$userId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function timeSlots(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->timeSlots();
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function getStoreCities(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getCityList();
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function getStoreLocations(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		$foId = $this->request->getVar('foId')??"";
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getStoreLocations($foId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function availableLocations(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getAvalableLocations();
		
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

			$requestModel = model('App\Models\StoreModel');
			$record = $requestModel->withDeleted()->find($id);
			if(!empty($record)){
				
				$data = array();
				$data['status'] ='NO';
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
	
	
		public function imageUpload() { 
	    
        helper(['form', 'url']);
        
        $id  = $this->request->getVar('id');
        
      /*  $input = $this->validate([
            'file' => [
                'uploaded[file]',
                'mime_in[file,image/jpg,image/jpeg,image/png]',
                'max_size[file,1024]',
            ]
        ]);
    
    
        if (!$input) {
           return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
        } else {*/
            
            $imagePath = 'images/store/';
            $img = $this->request->getFile('file')->store($imagePath, $id.'.jpg');;

            $data = [
               'image_path' =>  'api/writable/uploads/'.$img  
            ];
            
           $requestModel = model('App\Models\StoreModel');
    
            $result = $requestModel->update($id, $data);
           	return $this->publisResult(true,$result,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
        }
  //  }
  
  
  
  	public function updateStatus(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		 
				
					$data = array();
					if(!empty($input['storeId'])){
						$data['store_id'] = $input['storeId'];     
					}
					
					
					if(!empty($input['ssId'])){
						$data['store_section_id'] = $input['ssId'];     
					}
					
					if(!empty($input['scId'])){
						$data['store_category_id'] = $input['scId'];     
					}
					
					if(!empty($input['status'])){
						$data['status'] = $input['status'];     
					}
					
		
					$requestModel = model('App\Models\StoreSectionCatModel');
					if(!empty($input['id'])){
						 $requestModel->update($input['id'], $data);
						 $data['id'] = $input['id'];
					  }else{
							   
					    $insert_id = $requestModel->insert($data);
					    $data['id'] = $insert_id;
						return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
					}
   
					return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			
    		    
    		    
			
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
		public function updateServingStatus(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);

    		 
				
					$data = array();
					if(!empty($input['servingStatus'])){
						$data['serving_status'] = $input['servingStatus'];     
					}
					
		
					$requestModel = model('App\Models\StoreModel');
					if(!empty($input['id'])){
						 $requestModel->update($input['id'], $data);
						 $data['id'] = $input['id'];
					  }else{
							   
					    $insert_id = $requestModel->insert($data);
					    $data['id'] = $insert_id;
						return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
					}
   
					return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			
    		    
    		    
			
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
	public function servingStatus(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
		
			$storeId = $this->request->getVar('storeId');
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->servingStatus($storeId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function spTags(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
	    	$storeId = $this->request->getVar('storeId');
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->spTags($storeId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
//With limit and offset implementation. need to delete old functions once it is stable
	public function newList(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = !empty($this->request->getVar('limit'))?$this->request->getVar('limit'):'';
            $offset = !empty($this->request->getVar('offset'))?$this->request->getVar('offset'):0;
	        $status = $this->request->getVar('status');
	        $frId = $this->request->getVar('frId')??"";
	        $catId = $this->request->getVar('catId')??"";
	        $cityName = $this->request->getVar('cityName')??"";
	        $areaName = $this->request->getVar('area')??"";

			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->newGetList($limit,$offset,$status,$frId,$catId,$cityName,$areaName);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}

	public function newSearchStoresAdmin(){



		if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
			
		
			$keyword = $input['searchValue'];
			$limit = !empty($input['limit'])?$input['limit']:'';
            $offset = !empty($input['offset'])?$input['offset']:0;
			
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getnewAdminSearchStores($keyword,$limit,$offset);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	// To get the information displayed on settlements page in CMS
	public function getStoreSettlements(){



		if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
			
		
			$date = isset($input['date']) ? $input['date'] : date('Y-m-d');
			
			
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getStoreSettlements($date);
			$formattedList = array();
			
			if(!empty($list)){

				for($i=0;$i<=count($list);$i++){

				
					for($j=$i+1;$j<count($list);$j++){
						
						if($list[$j]->store_id == $list[$i]->store_id){
							
							$list[$i]->order_count = $list[$i]->order_count + $list[$j]->order_count;
							
							$list[$i]->COD = $list[$i]->pay_mode=='COD' ?$list[$i]->total_order : $list[$j]->total_order;
							$list[$i]->ONLINE =  $list[$i]->pay_mode=='ONLINE' ?$list[$i]->total_order : $list[$j]->total_order;
							$list[$i]->total_order = $list[$i]->total_order + $list[$j]->total_order;
							$list[$i]->total_tax = $list[$i]->total_tax + $list[$j]->total_tax;
							array_push($formattedList,$list[$i]);
						
							if($i <= count($list)){
								$i++;
							
							}
							
							
							
							
					   }
					   else{
							
							$list[$j]->COD = $list[$j]->pay_mode=='COD' ?$list[$j]->total_order : 0;
							$list[$j]->ONLINE =  $list[$j]->pay_mode=='ONLINE' ?$list[$j]->total_order : 0;
							array_push($formattedList,$list[$j]);
							
					   }
					   break;
					   
				}
					
					

			}
				
		}
		
			if(!empty($formattedList)){
			 
				return $this->publisResult(true,$formattedList,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
    
    public function getStoresByMarketingExe(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = !empty($this->request->getVar('limit'))?$this->request->getVar('limit'):'';
            $offset = !empty($this->request->getVar('offset'))?$this->request->getVar('offset'):0;
			$exeId = !empty($this->request->getVar('executive_id'))?$this->request->getVar('executive_id'):'';
	        

			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getStoresByMarketingExe($limit,$offset,$exeId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function newNearbyStores(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$latitude = $this->request->getVar('latitude'); 
			$longitude = $this->request->getVar('longitude');
			$limit = !empty($this->request->getVar('limit'))?$this->request->getVar('limit'):'';
            $offset = !empty($this->request->getVar('offset'))?$this->request->getVar('offset'):0;
			$userId = $this->request->getVar('userId');
			$categoryId = $this->request->getVar('categoryId');
			$sectionId = $this->request->getVar('sectionId');
			$tags = $this->request->getVar('tags')??"";
			$foId = $this->request->getVar('foId')??"";
			
			$requestModel = model('App\Models\StoreModel');
			$list = $requestModel->getNewNearbyStores($latitude,$longitude,$limit,$offset,$userId,$categoryId,$sectionId,$tags,$foId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(false,array(),BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function getStoreDashboard()
	{
	    
	    if($this->checkRequestMethod(BaseController::REQ_GET)){
	        
	        $storeId = $this->request->getVar('storeId')??""; 
	        $date = $this->request->getVar('date')??""; 
			
		    $requestModel = model('App\Models\StoreModel');
		    
		    $totalStoreAmount = $requestModel ->getStoreAmount($storeId);
		     $todayStoreAmount = $requestModel ->getStoreAmount($storeId,$date);
		    
    //         $totalProducts = $requestModel -> getProductsCount();
    //         $totalLocations = $requestModel -> getLocationsCount($foId);
    //         $totalStoresCount = $requestModel -> getStoresCount($foId); 
		  //  $totalEmployees = $requestModel ->getEmployeesCount($foId);
		  //  $totalCustomers = $requestModel ->getCustomerCount();
		  //  $foPaymentPending = $requestModel ->getFoAmount($foId);
		  //  $foPaymentSettled =0;
		  //  $foPaymentTotal = $requestModel ->getFoAmount($foId);
		  //  $totalOrdersAmount = $requestModel->getOrdersAmount();
		  //  $totalAppAmount = $requestModel->getAppAmount();
		  //  $finalAppAmount = $totalAppAmount - $foPaymentTotal;
		    
		    $data = array("totalStoreAmount"=>$totalStoreAmount,'todayStoreAmount'=>$todayStoreAmount);
		    
		    return $this->publisResult(true,$data,'Records Retrived Successfully',BaseController::HTTP_OK,BaseController::HTTP_OK); 
		
		} else{
	        
            return	$this->publisResult(false,null,'Required Params not exist in Request',BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
 
	}

}
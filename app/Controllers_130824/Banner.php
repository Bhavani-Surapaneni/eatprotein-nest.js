<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class Banner extends BaseController
{
      //'name', 'description', 'web_url', 'image_path', 'type', 'status', 'latitude', 'longitude', 'option_key', 'option_value'
   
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
					if(!empty($input['name'])){
						$data['name'] = $input['name'];     
					}

					if(!empty($input['description'])){
						$data['description'] = $input['description'];     
					}
					
					if(!empty($input['web_url'])){
						$data['web_url'] = $input['web_url'];     
					}
			
					
					if(!empty($input['type'])){
						$data['type'] = $input['type'];     
					}
				
					
					if(!empty($input['status'])){
						$data['status'] = $input['status'];     
					}
				   
						   $requestModel = model('App\Models\BannerModel');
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
	
		public function createBanner() { 
	    
        helper(['form', 'url']);
        
        $id  = $this->request->getVar('id');
        $name  = $this->request->getVar('name');
        $type  = $this->request->getVar('type');
        $option  = $this->request->getVar('option');
        $optionValue  = $this->request->getVar('optionValue');
        $latitude  = $this->request->getVar('latitude')??0;
        $longitude  = $this->request->getVar('longitude')??0;
         $radius  = $this->request->getVar('radius')??0;
        
            
            $imagePath = 'images/banner/';
            $img = $this->request->getFile('file')->store($imagePath, $id.'.jpg');;
            //base_url().
            $data = [
               'image_path' =>  'api/writable/uploads/'.$img  
            ];
            
           $requestModel = model('App\Models\BannerModel');
           
           if(empty($id)){
               $idata = array();
               $idata['name'] = $name;
                $insert_id = $requestModel->insert($data);
				$id = $insert_id;
           }
            $data['name'] = $name;
            $data['type'] = $type;
            $data['option_key'] = $option;
            $data['option_value'] = $optionValue;
            $data['latitude'] = $latitude;
            $data['longitude'] = $longitude;
            $data['radius'] = $radius;
            
             $result = $requestModel->update($id, $data);
           	return $this->publisResult(true,$result,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
        }
	
	public function list(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $status = $this->request->getVar('status');
	        $type  = $this->request->getVar('type');
            $option = $this->request->getVar('option');
            $latitude  = $this->request->getVar('latitude')??0;
            $longitude  = $this->request->getVar('longitude')??0;
            
			$requestModel = model('App\Models\BannerModel');
			$list = $requestModel->getBannerList($limit,$offset,$status,$type,$option,$latitude,$longitude);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function appBanners(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $status = $this->request->getVar('status');
	        $type  = $this->request->getVar('type');
            $option = $this->request->getVar('option');
            $latitude  = $this->request->getVar('latitude')??0;
            $longitude  = $this->request->getVar('longitude')??0;
            
			$requestModel = model('App\Models\BannerModel');
			$list = $requestModel->getAppBannerList($limit,$offset,$status,$type,$option,$latitude,$longitude);
		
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

			$requestModel = model('App\Models\BannerModel');
			$record = $requestModel->withDeleted()->find($id);
			if(!empty($record)){
				
				// $data = array();
				// $data['status'] ='DISABLED';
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
        $name  = $this->request->getVar('name');
        
   /*     $input = $this->validate([
            'file' => [
                'uploaded[file]',
                'mime_in[file,image/jpg,image/jpeg,image/png]',
                'max_size[file,1024]',
            ]
        ]);
    
    
        if (!$input) {
           return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
        } else {*/
            
            $imagePath = 'images/banner/';
            $img = $this->request->getFile('file')->store($imagePath, $id.'.jpg');
            //base_url().
            $data = [
               'image_path' => 'api/writable/uploads/'.$img  
            ];
            
           $requestModel = model('App\Models\BannerModel');
           
           if(empty($id)){
               $idata = array();
               $idata['name'] = $name;
                $insert_id = $requestModel->insert($data);
				$id = $insert_id;
           }
            $data['name'] = $name;
            $result = $requestModel->update($id, $data);
           	return $this->publisResult(true,$result,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK); 
        }


}
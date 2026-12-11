<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class Payments extends BaseController
{
      

	
	public function list(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$type= $this->request->getVar('type')??"app";  // app / fo / db
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $storeId= $this->request->getVar('storeId')??""; // STORE PAYMNETS
	        $dbId= $this->request->getVar('dbId')??""; // DB PAYMNETS
	        $foId= $this->request->getVar('foId') ??""; // FO PAYMNETS
	        $startDate= $this->request->getVar('fromDate') ??"";
	        $endDate= $this->request->getVar('toDate') ??"";
	        $sort= $this->request->getVar('sort') ??"";

		$list =array();
			
			if(strcmp($type, "fo") == 0){
			    	$requestModel = model('App\Models\FoPaymentModel');
			    	$list = $requestModel->getList($limit,$offset,$foId,$storeId,$startDate,$endDate);
			}else if(strcmp($type, "store") == 0){
			    	$requestModel = model('App\Models\StorePaymentModel');
			    	if(strcmp($sort, "order") == 0)
			        	$list = $requestModel->storePayments($limit,$offset,$storeId,$startDate,$endDate);
			        else 
			            $list = $requestModel->getList($limit,$offset,$storeId,$startDate,$endDate);
			}else if(strcmp($type, "db") == 0){
			    	$requestModel = model('App\Models\DbPaymentModel');
			    	$list = $requestModel->getList($limit,$offset,$dbId,$startDate,$endDate);
			}
		
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
	
	public function adminPaymentList(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$type= $this->request->getVar('type')??"app";  // app / fo / db
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $storeId= $this->request->getVar('storeId')??""; // STORE PAYMNETS
	        $dbId= $this->request->getVar('dbId')??""; // DB PAYMNETS
	        $foId= $this->request->getVar('foId') ??""; // FO PAYMNETS
	        $startDate= $this->request->getVar('fromDate') ??"";
	        $endDate= $this->request->getVar('toDate') ??"";
	       // $gBy = $this->request->getVar('gBy') ??"";

		$list =array();
			
			$requestModel = model('App\Models\FoPaymentModel');
			$list = $requestModel->adminPaymentList($limit,$offset,$foId,$storeId,$startDate,$endDate);
		
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function foPaymentlist(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$type= $this->request->getVar('type')??"app";  // app / fo / db
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $storeId= $this->request->getVar('storeId')??""; // STORE PAYMNETS
	        $dbId= $this->request->getVar('dbId')??""; // DB PAYMNETS
	        $foId= $this->request->getVar('foId') ??""; // FO PAYMNETS
	        $startDate= $this->request->getVar('fromDate') ??"";
	        $endDate= $this->request->getVar('toDate') ??"";
	       // $gBy = $this->request->getVar('gBy') ??"";

		$list =array();
			
			$requestModel = model('App\Models\FoPaymentModel');
			$list = $requestModel->adminFoList($limit,$offset,$foId,$storeId,$startDate,$endDate);
		
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function downloadFile(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$type= $this->request->getVar('type')??"app";  // app / fo / db
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
	        $storeId= $this->request->getVar('storeId')??""; // STORE PAYMNETS
	        $dbId= $this->request->getVar('dbId')??""; // DB PAYMNETS
	        $foId= $this->request->getVar('foId') ??""; // FO PAYMNETS
	        $startDate= $this->request->getVar('fromDate') ??"";
	        $endDate= $this->request->getVar('toDate') ??"";

		$list =array();
			
			if(strcmp($type, "fo") == 0){
			    	$requestModel = model('App\Models\FoPaymentModel');
			    	$list = $requestModel->getList($limit,$offset,$foId,$storeId,$startDate,$endDate);
			}else if(strcmp($type, "store") == 0){
			    	$requestModel = model('App\Models\StorePaymentModel');
			    	$list = $requestModel->getList($limit,$offset,$storeId);
			}else if(strcmp($type, "db") == 0){
			    	$requestModel = model('App\Models\DbPaymentModel');
			    	$list = $requestModel->getList($limit,$offset,$dbId);
			}
		
		
			if(!empty($list)){
			 
				return $this->publishResultDownload(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}

}
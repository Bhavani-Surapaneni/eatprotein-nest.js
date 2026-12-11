<?php

namespace App\Controllers;

class Dashboard extends BaseController
{

	
	public function getInfo()
	{
	    
	    if($this->checkRequestMethod(BaseController::REQ_GET)){
	        
	        $foId = $this->request->getVar('foId')??""; 
			
		    $requestModel = model('App\Models\DashboardModel');
		    
		    $totalOrders = $requestModel -> getOrdersCount($foId);
            $totalProducts = $requestModel -> getProductsCount();
            $totalLocations = $requestModel -> getLocationsCount($foId);
            $totalStoresCount = $requestModel -> getStoresCount($foId); 
		    $totalEmployees = $requestModel ->getEmployeesCount($foId);
		    $totalCustomers = $requestModel ->getCustomerCount();
		    $foPaymentPending = $requestModel ->getFoAmount($foId);
		    $foPaymentSettled =0;
		    $foPaymentTotal = $requestModel ->getFoAmount($foId);
		    $totalOrdersAmount = $requestModel->getOrdersAmount();
		    $totalAppAmount = $requestModel->getAppAmount();
		    $finalAppAmount = $totalAppAmount - $foPaymentTotal;
		    
		    $data = array("totalOrders"=>$totalOrders,"totalProducts"=>$totalProducts,"totalLocations"=>$totalLocations,"totalStoresCount"=>$totalStoresCount,"totalEmployees"=>$totalEmployees,
		    "totalCustomers"=>$totalCustomers,"totalPayments"=>$totalOrdersAmount,"totalAppAmount"=>$finalAppAmount, "foPaymentTotal"=>$foPaymentTotal,"foPaymentSettled"=>$foPaymentSettled,"foPaymentPending"=>$foPaymentPending);
		    
		    return $this->publisResult(true,$data,'Records Retrived Successfully',BaseController::HTTP_OK,BaseController::HTTP_OK); 
		
		} else{
	        
            return	$this->publisResult(false,null,'Required Params not exist in Request',BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
 
	}
	
	
	
	public function	getFoStoreList(){
	    
	    if($this->checkRequestMethod(BaseController::REQ_GET)){
	        
	        $foId = $this->request->getVar('foId')??""; 
			
		    $requestModel = model('App\Models\DashboardModel');
		    
		    $monthYear = $this->request->getVar('monthYear')??"";
		    $month='';
		    $year='';
		    if(!empty($monthYear)){
		        $myArr = explode('-',$monthYear);
		        $month = $myArr[0];
		        $year = $myArr[1];
		    }
		    $data = $requestModel -> getFoStoreList($foId,$month,$year);
		    
		    return $this->publisResult(true,$data,'Records Retrived Successfully',BaseController::HTTP_OK,BaseController::HTTP_OK); 
		
		} else{
	        
            return	$this->publisResult(false,null,'Required Params not exist in Request',BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
	public function getDboyPayments()
	{
	    
	    if($this->checkRequestMethod(BaseController::REQ_GET)){
	        
	        $dbId = $this->request->getVar('dbId')??""; 
	        $week = $this->request->getVar('week')??"";
	        $weekStart='';
	        $weekEnd ='';
	        $totalAmount=0;
	        $weeklyAmount=0;
	        
	        
	        if(!empty($week)){
	            $weekArr = explode('to',$week);
	            $weekStart = $weekArr[0];
	            $weekEnd = $weekArr[1];
	          
	        }
			
		    $requestModel = model('App\Models\DashboardModel');
		   
		    $totalAmount = $requestModel->getDeliveryBoyTotalAmount($dbId);
		    $weeklyAmount = $requestModel->getDeliveryBoyTotalAmount($dbId,$weekStart,$weekEnd);
		 
		    
		    $data = array("totalAmount"=>$totalAmount,"weeklyAmount"=>$weeklyAmount);
		    
		    return $this->publisResult(true,$data,'Records Retrived Successfully',BaseController::HTTP_OK,BaseController::HTTP_OK); 
		
		} else{
	        
            return	$this->publisResult(false,null,'Required Params not exist in Request',BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
 
	}
	
	
}

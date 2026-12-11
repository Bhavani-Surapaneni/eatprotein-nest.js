<?php

namespace App\Controllers;

class Dashboard extends BaseController
{

	
	public function getInfo()
	{
	    
	    if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		    $requestModel = model('App\Models\DashboardModel');
		    
		    $totalOrders = $requestModel -> getOrdersCount();
            $totalProducts = $requestModel -> getProductsCount();
            $totalLocations = $requestModel -> getLocationsCount();
            $totalStoresCount = $requestModel -> getStoresCount(); 
		    $totalEmployees = $requestModel ->getEmployeesCount();
		    $totalCustomers = $requestModel ->getCustomerCount();
		    
		    $data = array("totalOrders"=>$totalOrders,"totalProducts"=>$totalProducts,"totalLocations"=>$totalLocations,"totalStoresCount"=>$totalStoresCount,"totalEmployees"=>$totalEmployees,
		    "totalCustomers"=>$totalCustomers,"totalPayments"=>"150000","totalAppAmount"=>"145200");
		    
		    return $this->publisResult(true,$data,'Records Retrived Successfully',BaseController::HTTP_OK,BaseController::HTTP_OK); 
		
		} else{
	        
            return	$this->publisResult(false,null,'Required Params not exist in Request',BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
 
	}
	
}

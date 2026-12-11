<?php

namespace App\Controllers;

class Home extends BaseController
{
	public function index()
	{
		return view('welcome_message');
	}
	
	
	public function getInfo()
	{
	    
	    if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		     $errors = $this->validateRequest($input,'city');
    				if(!empty($errors)){
    				 return   $this->publisResult(false,$errors,'Required Parms are missing',BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);
    				}
		    return $this->publisResult(true,null,'Records Retrived Successfully',BaseController::HTTP_OK,BaseController::HTTP_OK); 
		
		} else{
	        
            return	$this->publisResult(false,null,'Required Params not exist in Request',BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
 
	}
	
	
	
	 public function getLocationInfo()
    {
        $pincode =  $this->request->getVar('pincode');
        
       // echo $pincode;
         $url = "https://api.postalpincode.in/pincode/$pincode";
 
   
        $curl = curl_init($url);
        
       
            
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            
        $result = curl_exec($curl);
        
        $httpcode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $resultData = json_decode($result,true);
        
        //$resultData["result"] ;
    /* close curl */
        curl_close($curl);
      
        if(!empty($resultData) && strcmp($resultData[0]['Status'],"Success") == 0){
            
            $pincodeData = array();
            $pincodeData["TotalAreas"] = $resultData[0]['Message'];
            $pincodeData["Mandal"] = $resultData[0]['PostOffice'][0]['Block'];
            $pincodeData["District"] = $resultData[0]['PostOffice'][0]['District'];
            $pincodeData["State"] = $resultData[0]['PostOffice'][0]['State'];
            $pincodeData["Country"] = $resultData[0]['PostOffice'][0]['Country'];
            $pincodeData["places"] = $resultData;
             return $this->publisResult(true,$pincodeData,'Records Retrived Successfully',BaseController::HTTP_OK,BaseController::HTTP_OK); 
             
        }   else{
	        
            return	$this->publisResult(false,null,'No Location Found',BaseController::HTTP_OK,BaseController::HTTP_OK);	 
            
	    } 
         
             
       
    }  
}

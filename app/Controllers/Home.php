<?php

namespace App\Controllers;

use Firebase;
use Kreait\Firebase\Messaging\CloudMessage;
require_once(APPPATH."Libraries/Firebase.php");

class Home extends BaseCommonController
{
	public function index()
	{
		return view('welcome_message');
		//Azaad

    $firebase = new Firebase();
	

//$messaging = $firebase->messaging();
   // $firestore = $firebase->getFirestore();
$messaging  = $firebase->getMessaging();



$deviceToken = 'eic7beCgQyOFg5hi-H3G_a:APA91bG4rfbh2YIPKcjFRc5mLH3xO9t-1nO0PSmHFGCWvIY5J4E66BETn2wd6qAV3apIz4xxok6LTVhQKBWwtwI66QXF4st03xt-rk_rohDpFFznX-9Pet0';


$notification = array(
    'title' => 'Azaads Notification',
    'body' => 'This is an Azaads notification',
);
$message = CloudMessage::fromArray([
    'token' => $deviceToken,
    'notification' => array(
		'title' => 'Azaads Notification',
		'body' => 'This is an Azaads notification',
	),
    'data' => [], // optional
]);

$result = $messaging->send($message);
echo "<pre>";
print_r($result);
die;

//End Azaad
	}
	
	
	public function refreshFcmeAuthToken()
	{
	    
	    $this->refreshFirebaseAuthToken();
	    
 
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
		public function refreshFAuthToken()
	{
	    
	    if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		     $data = $this->refreshFirebaseAuthToken();
    			
		    return $this->publisResult(true,$data,'Records Retrived Successfully',BaseController::HTTP_OK,BaseController::HTTP_OK); 
		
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
    
    public function dumpStorePrices(){
        
        $db = \Config\Database::connect();
        $requestModel = model('App\Models\PriceModel');
					
							   
					

        $builder = $db->table('store s');
        $builder2 = $db->table('store_product sp');
        $builder3 = $db->table('product_price pp');
            
        $builder->select('s.id'); 
        $builder2->select('sp.product_id'); 
        $builder3->select('pp.*'); 
        
        
            $builder->where('id !=',62);  
             
             
        $query = $builder->get();
        
       
          $storeIds = $query->getResult();
           //now get all the products added for that store from store_product table
        foreach($storeIds as $id){

            $storeId = $id->id;
            echo '<p><strong>storeID->'.$storeId.'</strong></p>';
               
        
        
            $builder2->where('sp.store_id',$storeId);  
             
             
        $query2 = $builder2->get();
        
       
          $productIds = $query2->getResult();

           //now get all the product price variations for each product from product_price table from master store (storeId 62)) 

           foreach($productIds as $pid){
                $productId = $pid->product_id;
               
        
        
            $builder3->where('pp.store_id',62);  
            $builder3->where('pp.product_id',$productId);  
             
             
        $query3 = $builder3->get();
        
       
          $productPrices = $query3->getResult();

          //Now we need to insert these variations in product_price table by replacing master store id with the actual store id
          foreach($productPrices as $proPrice){
            $proPrice->store_id = $storeId;
            $insert_id = $requestModel->insert($proPrice);
            echo '<p><strong>ProductId->'.$proPrice->product_id.'--Quantity->'.$proPrice->quantity.'</strong></p>';
           
          }
          

          

           }

          
           
            
            
        }
      
        
       
    }
}

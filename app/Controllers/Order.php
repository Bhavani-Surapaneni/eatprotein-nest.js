<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
use Firebase;
use Kreait\Firebase\Messaging\CloudMessage;
require_once(APPPATH."Libraries/Firebase.php");

require_once(APPPATH."Libraries/razorpay/Razorpay.php");
use Razorpay\Api\Api;

 
class Order extends BaseController
{
      
      	public function cartTotal(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
	     
	     $requestModel = model('App\Models\OrderModel');
	   //  $reqCartModel = model('App\Models\CartModel');

				// 	$cId="";
				// 	$cType="";
					
					
				// 	if(!empty($input['cId'])){
				// 			$cId = $input['cId'];   
				// 	}
					
				// 	if(!empty($input['cType'])){
				// 			$cType = $input['cType'];   
				// 	}
				
					
					
				// 	if(!empty($input['userId'])){
						
						
				// 		$data['user_id'] = $input['userId'];   
						
				// 		$priceData =  $reqCartModel->getCartTotalWithoutCoupon($input['userId'],$cId,$cType,"");
			
						
				// 	}
					
                                        
                             $cartitems =  $requestModel->getCartList($input['userId']);         
                 
				 return $this->publisResult(true,$cartitems,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			
    		    
    		    
			
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
   
	public function placeOrder(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
	     
	     $requestModel = model('App\Models\OrderModel');
	     $reqCartModel = model('App\Models\CartModel');
	     $reqAddressModel = model('App\Models\OrderAddressModel');
	     $reqStoreModel = model('App\Models\OrderStoreModel');
	     $reqPayModel = model('App\Models\OrderPayModel');
	     $reqItemsModel = model('App\Models\OrderItemModel');
	     $reqLogModel = model('App\Models\OrderLogModel');
	     $reqCouponModel = model('App\Models\CouponModel');
         $userPromoCodeModel = model('App\Models\UserPromoCodeModel');
	     $promoCodeModel = model('App\Models\PromoCodeModel');
	     $paymentUtilModel = model('App\Models\PaymentUtilModel');
	     
	     
	     
	    //$orderCount = $requestModel->getCount($input['userId']);
	    //$referedUser = $requestModel->getRefUser($input['userId'])->refer_by;
	  
	
	     $addressModel = model('App\Models\UserAddressModel');

					$data = array();
					$addressData = array();
					
					$cId="";
					$cType="";
					$storeId="";
					$totalRoundoff=0;
					
					if(!empty($input['cId'])){
							$cId = $input['cId'];   
					}
					
					if(!empty($input['cType'])){
							$cType = $input['cType'];   
					}
					
					if(!empty($input['storeId'])){
							$storeId = $input['storeId'];   
					}else{
					    	$storeId = "1";
					}
				
					
					
					if(!empty($input['userId'])){
						
						
						$data['user_id'] = $input['userId'];   
						
						$priceData =  $reqCartModel->getCartTotalWithoutCoupon($input['userId'],$cId,$cType,$storeId);
					
						

						$data['total_items'] =  $priceData->totalItems;
						$data['cart_total'] = $priceData->cartTotal;
						$data['items_cost'] = $priceData->itemsCost;
						$data['offer_price'] = $priceData->offerPrice;
						$data['item_total'] = $priceData->itemTotal;
						$data['total_tax'] = $priceData->taxTotal;
						$data['total_roundoff'] = $priceData->totalRoundoff;
						$data['coupon_applied'] = $priceData->cApplied;
						$data['coupon_percentage'] = $priceData->cPercent;
						$data['coupon_amount'] = $priceData ->cAmount;
						$data['refer_id'] = $priceData->refById;
						$data['refer_percent'] = $priceData->cRPercent;
						$data['delivery_charge'] = $priceData->deliveryCharge;
					
					    if(!empty($priceData->cType)){
					         $data['coupon_type'] = $priceData->cType;
					         $data['coupon_code'] = $input['cId'];   
					    }else if(!empty($input['cType'])) {
						    $data['coupon_type'] = $input['cType'];   
				        }
						
					$totalRoundoff = $priceData->totalRoundoff;
					
					//	$data['max_limit'] = $refPercent ->max_limit;
						
				// 		if(!empty($priceData ->cId))
				// 		$data['cId'] = $priceData ->cId;
						
					}
					  
					
						
					if(!empty($input['addressId'])){
						$data['address_id'] = $input['addressId']; 
						$addressInfo = $addressModel->getAddress($input['addressId']);
						$addressData['address'] = $addressInfo->address;
						$addressData['landmark'] = $addressInfo->flat_apartment;
						$addressData['latitude'] = $addressInfo->latitude;
						$addressData['longitude'] = $addressInfo->longitude;
					}
					
					if(!empty($input['paymentType'])){
						$data['payment_type'] = $input['paymentType'];     
					}
					
		
					if(!empty($input['status'])){
						$data['status'] = $input['status'];     
					}
				   
					  
						
							 $insert_id = $requestModel->insert($data);
							 $data['id'] = $insert_id;
							   
						if(strcmp($data['coupon_applied'], "YES") == 0 && strcmp($data['coupon_type'],"FIRST") ==0 ){
						   $cData = array();
						   $cData['refer_id'] = $input['userId'];
						   $cData['user_id'] = $data['refer_id'];
						   $cData['percentage'] = $data['refer_percent'];
						   
						   $refPercent = $requestModel->getRefBonus();
						   
						   $cData['max_limit'] = $refPercent->max_limit;
						   $expireDate = date('Y-m-d', strtotime("+$refPercent->expire_days days", time()));
						 
						   $cData['expire_date'] = $expireDate;
						   $cData['order_id'] = $insert_id;
						   $reqCouponModel->insert($cData);
						   
						   
						    $couponUsageModel = model('App\Models\CouponUsageModel');
						    $cuData = array();
						    $cuData['user_id'] = $input['userId'];
						    $cuData['coupon_code'] = $data['refer_id'];
						    $cuData['phone'] = $requestModel->getOrderUserPhone($input['userId']);
						    $couponUsageModel->insert($cuData);
						   
						}else if(strcmp($data['coupon_applied'], "YES") == 0 && strcmp($data['coupon_type'],"COUPON") ==0 ){
						  
						   $reqCouponModel->where('id',$cId)->delete();
						}else if(strcmp($data['coupon_applied'], "YES") == 0 && strcmp($data['coupon_type'],"PROMO") ==0){
						    
					
						  if(!empty($input['cId'])){
						   
						     $pCode = $promoCodeModel->where("code",$input['cId'])->first();
						     
						   
						    
						     if(!empty($pCode)){
						         
						          $pCodeId =$pCode['id'];
						          //update usage count
						          
						        $usedCount = ($pCode['used_count'])+1;    	
                				$promoCodeModel
                                    ->where('id', $pCodeId)
                                    ->set(['used_count' => $usedCount])
                                    ->update();
						      
						      //insert user_promo record.
						        $updata = array();
                    		    $updata['user_id'] = $input['userId'];      
                    		    $updata['promo_id'] = $pCodeId;
                    		    $updata['user_phone'] = $requestModel->getOrderUserPhone($input['userId']);
                			    $userPromoCodeModel->insert($updata);
                			  }
					       }
						}
							   // Save Order Address
							   $addressData['order_id'] = $insert_id;
							   $reqAddressModel->insert($addressData);
							   
							   
							 $emailStores = [];
							 $emailItemsByStore = [];
							   
							   //Save Order Stores
							 $cartStores =  $requestModel->getCartStores($input['userId']);
							 $storeOrderId ="";
							 foreach($cartStores as $cartStore){
							     $storePrice =  $requestModel->getCartTotal($input['userId'],$cartStore->store_id);
							     
							     $storeData = array();
							     $storeData['order_id'] = $insert_id;
							     $storeData['store_id'] = $cartStore->store_id;
							     $storeData['store_price'] = $storePrice->totalRoundoff;
							     $storeData['items_price'] = $storePrice->itemTotal;
							     $storeData['offer_price'] = $storePrice->offerPrice;
							     $storeData['total_price'] = $storePrice->itemTotal;
							     $storeData['tax'] = $storePrice->taxTotal;
							     
							     // update store amount and store id in payments. //Payment & Settlements NOT USED HERE.-BK
							 //   $psData['amount'] = ($storePrice->itemTotal - $storePrice->offerPrice);
							 //   $psData['store_id'] = $cartStore->store_id;
							 //   $paymentUtilModel ->insert($psData); 
							    
							    
                                $storeOrderId =  $stoId = $reqStoreModel->insert($storeData);
                                
                                $storeLog = array();
                                $storeLog['order_id'] = $insert_id;
                                $storeLog['store_id'] = $cartStore->store_id;
                                $storeLog['status'] = "0";
                                $storeLog['status_text'] = "Order Placed";
                                $storeLog['updated_by'] = $input['userId'];
                                $storeLog['notes'] = "Order placed by user.";
                                $reqLogModel->insert($storeLog);
                           
                            // To Store     
                              $stInfo = $requestModel->getUserTokens("",$cartStore->store_id);
                                if(!empty($stInfo)){
                                    $this->fcm_notification($stInfo->notification_token,"EatProtein Orders","New Order Request",$insert_id,$stoId, $stInfo->os_type,$cartStore->store_id);
                                }
                                
                                $srequestModel = model('App\Models\StoreModel');
$sdata = (array) $srequestModel->find($cartStore->store_id);

$emailStores[(string) $cartStore->store_id] = [
    'name' => $sdata['name'] ?? '',
    'location_name' => $sdata['location_name'] ?? '',
];
                          
                            }
                            
                            
                            //Save Payment details
                            $payData = array();
                            $payData['order_id'] = $insert_id;
                            $orderPays = $input['orderPay'];
                           
                            foreach($orderPays as $orderPay){
                             
					        
					        if(!empty($orderPay['refId'])){
						        $payData['ref_id'] = $orderPay['refId'];     
					        }
					        
					        if(!empty($orderPay['payPartner'])){
						        $payData['pay_partner'] = $orderPay['payPartner'];     
					        }
					        
					        if(!empty($orderPay['amount'])){
						        $payData['amount'] = $orderPay['amount'];     
					        }
					        
					        if(!empty($orderPay['notes'])){
						        $payData['notes'] = $orderPay['notes'];     
					        }
					        
					        if(!empty($orderPay['paymentType'])){
						        $payData['pay_mode'] = $orderPay['paymentType']; 
						      
						      if(strcmp($orderPay['paymentType'], "WALLET") == 0){
						         $this-> deductWallet($orderPay['amount'],$input['userId'],"Order Placed $insert_id",$insert_id);
						      }
					       
					           if(strcmp($orderPay['paymentType'], "ONLINE") == 0){
						         // DO PAYMENT CAPTURE HERE - BK
						        $this-> capturePayment($orderPay['refId'],$totalRoundoff);
						      }     
					        }
						      
					         $reqPayModel->insert($payData);
                            }
                            
                            //Order Items
                            $itemData = array();
                             $cartitems =  $requestModel->getCartList($input['userId']);
							 foreach($cartitems as $cartitem){
							     $itemData['order_id'] = $insert_id;
							     $itemData['store_id'] = $cartitem->store_id;
							     $itemData['name'] = $cartitem->name;
							     $itemData['product_id'] = $cartitem->prodId;
							     $itemData['price_id'] = $cartitem->priceId;
							     $itemData['quantity'] = $cartitem->cartQuantity;
							     $itemData['measure'] = $cartitem->productQuantity;
							     $itemData['total_price'] = $cartitem->itemTotal;
							     $itemData['price'] = $cartitem->price;
							     $itemData['c_gst'] = $cartitem->c_gst;
							     $itemData['s_gst'] = $cartitem->s_gst;
							     $itemData['total_tax'] = $cartitem->taxTotal;
							     $itemData['offer_price'] = $cartitem->offer_price;
							     $itemData['item_total'] = $cartitem->itemTotal;
							     // below 3 lines update % shares.
							    $itemData['app_share'] = $cartitem->appShare;
							    $itemData['f_share'] = 0;//$cartitem->fShare;
							    // $itemData['store_amount'] = $cartitem->itemTotal - ($cartitem->appShare + $cartitem->fShare);
							    
                                $reqItemsModel->insert($itemData);
                                $emailItemsByStore[(string) $cartitem->store_id][] = [
                                    'product_name' => $cartitem->name ?? '',
                                    'quantity' => (float) ($cartitem->cartQuantity ?? 0),
                                    'price' => (float) ($cartitem->price ?? 0),
                                    'offer_price' => (float) ($cartitem->offer_price ?? 0),
                                    ];
                            }
                            
                            
                            $this->updateAppFoShare($input['userId'],$storeId,$cId,$cType,$insert_id,$storeOrderId);
                           
                            //delete Cart Items
                          $cartRequestModel = model('App\Models\CartModel');
                          $cartRequestModel->where('user_id', $input['userId'])->delete();
                           
                           
                            // To User
                            $ouInfo = $requestModel->getUserTokens($input['userId'],"");
                                if(!empty($ouInfo)){
                                    $this->fcm_notification($ouInfo->notification_token,"EatProtein Orders","Your order placed successfuly",$insert_id,$stoId, $ouInfo->os_type,"");
                                }
                           
                            // To Admin
                            // $auInfo = $requestModel->getAdminTokens(); 
                            // if(!empty($auInfo)){
                            //         $this->fcm_notification($auInfo->notification_token,"EatpPotein Orders","New Order Request.",$insert_id,$stoId, $auInfo->os_type,"");
                            //     }
                                
                         
                         
                         
                 
				 // Send order emails after the order-processing steps above.
// If you use a database transaction, place this AFTER a successful commit.

$customer = isset($addressInfo) ? (array) $addressInfo : [];

$customerName = (string) ($customer['name'] ?? '');
$customerPhone = (string) ($customer['phone'] ?? '');
$customerEmail = (string) ($customer['email'] ?? '');

$customerAddress = implode(', ', array_filter(
    [
        trim((string) ($customer['flat_apartment'] ?? '')),
        trim((string) ($addressData['address'] ?? '')),
    ],
    static fn ($value) => $value !== ''
));

foreach ($emailItemsByStore as $emailStoreId => $emailItems) {
    $emailStore = $emailStores[$emailStoreId] ?? [];

    try {
        $this->sendMail(
            (string) ($emailStore['name'] ?? ''),
            (string) ($emailStore['location_name'] ?? ''),
            $emailItems,
            $customerName,
            $customerPhone,
            $customerEmail,
            $customerAddress,
            $insert_id
        );
    } catch (\Throwable $exception) {
        // Email failure must not turn an already-created order
        // into an API failure and cause the customer to reorder.
        log_message(
            'error',
            'Order email failed for order {orderId}, store {storeId}: {message}',
            [
                'orderId' => $insert_id,
                'storeId' => $emailStoreId,
                'message' => $exception->getMessage(),
            ]
        );
    }
}

return $this->publisResult(
    true,
    $data,
    BaseController::RECORD_CREATED_UPDATED_SUCCESS,
    BaseController::HTTP_OK,
    BaseController::HTTP_OK
);
			
    		    
    		    
			
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}


//second one


// public function placeOrder()
// {
//     $request = \Config\Services::request();

//     $data = $request->getJSON(true);

//     $storeName    = $data['store_name']    ?? '';
//     $locationName = $data['location_name'] ?? '';
//     $items        = $data['items']         ?? [];

//     if (empty($items)) {
//         return $this->response->setJSON([
//             'status'  => false,
//             'message' => 'No items provided'
//         ])->setStatusCode(400);
//     }

//     // =========================
//     // SEND EMAIL (no DB writes — pure test flow)
//     // =========================
//     $this->sendMail($storeName, $locationName, $items);

//     return $this->response->setJSON([
//         'status'  => true,
//         'message' => 'Order placed successfully'
//     ]);
// }

// public function placeOrder()
// {
//     $request = \Config\Services::request();

//     $data = $request->getJSON(true);

//     $storeName    = 'Test Store 66';
//     $locationName = 'Hoodi, BLR, KA - 48';
//     $items        = [];

//     $customerName    = 'Bhavani S';
//     $customerPhone   = '9876543210';
//     $customerEmail   = 'bhavani@ep.in';
//     $customerAddress = 'Munikadirappa Layout, BLR, KA - 48';

//     // if (empty($items)) {
//     //     return $this->response->setJSON([
//     //         'status'  => false,
//     //         'message' => 'No items provided'
//     //     ])->setStatusCode(400);
//     // }

//     // =========================
//     // SEND EMAIL (no DB writes — pure test flow)
//     // =========================
//     $this->sendMail($storeName, $locationName, $items, $customerName, $customerPhone, $customerEmail, $customerAddress);

//     return $this->response->setJSON([
//         'status'  => true,
//         'message' => 'Order placed successfully'
//     ]);
// }

	public function getRefBouns(){
	    
	     if($this->checkRequestMethod(BaseController::REQ_GET)){
	       $requestModel = model('App\Models\OrderModel');
	       
	         $refPercent = $requestModel->getRefBonus();
	         
	         $result = date('Y-m-d', strtotime("+$refPercent->expire_days days", time()));
	         
	         
			echo $result. " MAX LIMIT ".$refPercent->expire_days;
			
			//expire_date
	     }
	    
	}
	
	public function deductWallet($amount,$userId,$reason,$orderId){
	    
	    $requestModel = model('App\Models\UserWalletModel');
	    $reqLogModel = model('App\Models\WalletLogModel');
	    $wLog = array();
	    
	    
	    $wallet = $requestModel->where("user_id",$userId)->find();
	    
	    if(!empty($wallet)){
	        $updateData = array();
	        $updateData["available_total"] =$wallet[0]['available_total']-$amount;
	        $requestModel->update($wallet[0]['id'], $updateData);
	        $wLog['wallet_id'] = $wallet[0]['id'];
	    }
	   // else{
	   //     $updateData = array();
	   //     $updateData['user_id'] =$userId;
	   //     $updateData['available_total'] = $amount; 
	   //     $insertId = $requestModel->insert($updateData);
	   //     $wLog['wallet_id'] = $insertId;
	   // }
	    
	    
           $wLog['type'] = "DEBIT";
           $wLog['user_id'] = $userId;
           $wLog['amount'] = $amount;
           $wLog['reason'] = $reason;
           $wLog['ref_id'] = $reason;
           $wLog['note'] = "";
         
           $reqLogModel->insert($wLog);
	}
	
	public function updateWallet($amount,$userId,$reason,$orderId){
	    
	    $requestModel = model('App\Models\UserWalletModel');
	    $reqLogModel = model('App\Models\WalletLogModel');
	    $wLog = array();
	    
	    
	    $wallet = $requestModel->where("user_id",$userId)->find();
	    
	    if(!empty($wallet)){
	        $updateData = array();
	        $updateData["available_total"] =$wallet[0]['available_total']+$amount;
	        $requestModel->update($wallet[0]['id'], $updateData);
	        $wLog['wallet_id'] = $wallet[0]['id'];
	    }else{
	        $updateData = array();
	        $updateData['user_id'] =$userId;
	        $updateData['available_total'] = $amount; 
	        $insertId = $requestModel->insert($updateData);
	        $wLog['wallet_id'] = $insertId;
	    }
	    
	    
           $wLog['type'] = "CREDIT";
           $wLog['user_id'] = $userId;
           $wLog['amount'] = $amount;
           $wLog['reason'] = $reason;
           $wLog['ref_id'] = $reason;
           $wLog['note'] = "Order / Partial Order cancelled.";
         
           $reqLogModel->insert($wLog);
	}
	
		
		public function orderCouponTest(){
	    
	   if($this->checkRequestMethod(BaseController::REQ_GET)){
	    $cId =$this->request->getVar('cId');
	    $userId = $this->request->getVar('userId');
	    $cType = $this->request->getVar('cType');
	    $storeId = $this->request->getVar('cType');
	   
	    $requestModel = model('App\Models\OrderModel');
	   	$priceData =  $requestModel->getCartTotalWithoutCoupon($userId,$cId,$cType,$storeId);
	   
	    
        return $this->publisResult(true,$priceData,"Retrived Successfully.",BaseController::HTTP_OK,BaseController::HTTP_OK);
   }else{
        return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 

   }
	    
	}
	public function cancelOrder(){
	    
	   if($this->checkRequestMethod(BaseController::REQ_GET)){
	    $orderId =$this->request->getVar('orderId');
	    $userId = $this->request->getVar('userId');
	    $cancelBy = $this->request->getVar('cancelBy');
	    
	    $requestModel = model('App\Models\OrderModel');
	    $reqStoreModel = model('App\Models\OrderStoreModel');
	    $reqLogModel = model('App\Models\OrderLogModel');
	    
	    $updateData = array();
	    $updateData["order_status"] ="6";
	    
	    $requestModel->update($orderId, $updateData);
	    
	   
	    $oStores =  $requestModel->getOrderStores($orderId);
		
		foreach($oStores as $oStore){
		    
		    $osData = array();
	        $osData["status"] =6;
	        
	        $reqStoreModel->update($oStore->id,$osData);
		    
		   $storeLog = array();
           $storeLog['order_id'] = $orderId;
           $storeLog['store_id'] = $oStore->store_id;
           $storeLog['status'] = "6";
           $storeLog['status_text'] = "Order cancelled.";
           $storeLog['updated_by'] = $cancelBy;
           $storeLog['notes'] = "Order Cancelled.";
           $reqLogModel->insert($storeLog);
           
           $stInfo = $requestModel->getUserTokens("",$oStore->store_id);
            if(!empty($stInfo) && strcmp($userId,$cancelBy) ==0){
                $this->fcm_notification($stInfo->notification_token,"EatProtein Orders","Order cancelled",$orderId,"", $stInfo->os_type,$oStore->store_id);
            }
							     
		}
		
		 $order = $requestModel->find($orderId);
	    if(strcmp($order['payment_type'], "COD") !== 0){
	        // DO REFUND HERE - BK
	        $this->updateWallet($order['total_roundoff'],$userId,"Cancelled Order ID :".$orderId,$orderId);

	    }
	    
	    // To User
        $ouInfo = $requestModel->getUserTokens($userId,"");
        
        $msg= "Regret for the inconvenience. Your order was canceled by Store.";
        if(strcmp($userId,$cancelBy) ==0){
            $msg= "Your order cancelled.";
        }
            if(!empty($ouInfo)){
                $this->fcm_notification($ouInfo->notification_token,"EatProtein Orders",$msg,$orderId,"", $ouInfo->os_type,"");
            }
       
       // To Admin
        $auInfo = $requestModel->getAdminTokens(); 
        if(!empty($auInfo)){
                $this->fcm_notification($auInfo->notification_token,"EatProtein Orders","Order cancelled.",$orderId,"", $auInfo->os_type,"");
            }
        return $this->publisResult(true,$updateData,"Order Canceled Successfully.",BaseController::HTTP_OK,BaseController::HTTP_OK);
   }else{
        return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 

   }
	    
	}
	
	public function cancelStoreOrder(){
	    
	    if($this->checkRequestMethod(BaseController::REQ_GET)){
    	    
    	    $orderId =$this->request->getVar('orderId');
    	    $storeId =$this->request->getVar('storeId');
    	    $userId = $this->request->getVar('userId');
    	    $cancelBy = $this->request->getVar('cancelBy');
    	    

    	    $requestModel = model('App\Models\OrderModel');
    	    $reqStoreModel = model('App\Models\OrderStoreModel');
    	    
    	     $osData = array();
    	     $osData["status"] ="6";
    	        
    	    $store =  $reqStoreModel->where("order_id",$orderId)->where("store_id",$storeId)->find();
    	     
    		 $reqStoreModel->update($store[0]['id'],$osData);  
    		 
    		 
    		 $storeLog = array();
             $storeLog['order_id'] = $orderId;
             $storeLog['store_id'] = $storeId;
             $storeLog['status'] = "6";
             $storeLog['status_text'] = "Store Order cancelled.";
             $storeLog['updated_by'] = $cancelBy;
             $storeLog['notes'] = "Store Order Cancelled.";
             
             $reqLogModel = model('App\Models\OrderLogModel');
            $reqLogModel->insert($storeLog);
            $order = $requestModel->find($orderId);
	        
	        if(strcmp($order['payment_type'], "COD") !== 0){
	            // DO REFUND HERE - BK
                $this->updateWallet($store[0]['store_price'],$userId,"Cancelled Order ID : $orderId , Store ID:  $storeId",$orderId);
	        }
            return $this->publisResult(true,$osData,"Order Canceled Successfully.",BaseController::HTTP_OK,BaseController::HTTP_OK);

	   }else{
        return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
        }
	   
	}
	
/*	public function updateStoreOrder(){
	    $requestModel = model('App\Models\OrderModel');
	    $reqStoreModel = model('App\Models\OrderStoreModel');
	    
	    
	}*/
	
	
	public function updateOrderShare(){
	    
	   	if($this->checkRequestMethod(BaseController::REQ_GET)){
	    
	    
	    
	    $this->updateAppFoShare(155,1,"","NA",30,30);
	   
       }else{
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
    
       }
	    
	}
	
	
		public function updateAppFoShare($userId,$storeId,$cId,$cType,$orderId,$storeOrderId){
	    
	    $reqCartModel = model('App\Models\CartModel');
	   $reqModel = model('App\Models\PaymentModel');
	   $dbReqModel = model('App\Models\DbPaymentModel');
	   $foReqModel = model('App\Models\FoPaymentModel'); 
	   $storeReqModel = model('App\Models\StorePaymentModel');
	   $reqStoreModel = model('App\Models\StoreModel');
	   $userModel = model('App\Models\UserModel');
	  
	   $requestOrderModel = model('App\Models\OrderModel');
	   $reqStorOrderModel = model('App\Models\OrderStoreModel');
	     
	   $orderInfo =   $requestOrderModel->find($orderId);
	  $storeOrderInfo =   $reqStorOrderModel->find($storeOrderId);
	     
	  // $appShare = $requestOrderModel->getStoreOrderAppShare($storeId,$orderId);    //->where('dated',$orderInfo['dated'])->find();
	  
	   $foConfigData = $reqCartModel->getPackageCharges($userId,$storeId,$cId,$cType);
        // FETCH FO % from Store
	   $storeInfo = $reqStoreModel->find($storeId);
	   $userInfo = $userModel->find($storeInfo['franchise_id']);
	   
	   $foId = 0;
	   $foAmount = 0;
	   
	  
	   $updateData = array();
	     if($orderInfo['delivery_charge'] > 0){
	             $updateData['total_app_share'] = $foConfigData->totalAppShare + $orderInfo['delivery_charge'];
	           
	       }else{
	           $updateData['total_app_share'] = $foConfigData->totalAppShare;
	       }
	       
	     //  ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge))
	       
	        $updateData['delivery_charges'] = $orderInfo['delivery_charge'];
	        $updateData['actual_db_charge'] = $storeInfo['delivery_charge'];
	       // $updateData['coupon_cost'] = $foConfigData->couponCost;
	      //replaced the above line with below line to store the coupon_amount . earlier it was toring as 0 --Azaad
	      $updateData['coupon_cost'] = $orderInfo['coupon_amount'];
	        $updateData['package_charge'] = $foConfigData->packageCharge;
	        $updateData['platform_fee'] = $foConfigData->platFormFee;
	        $foChargesCost = ($updateData['total_app_share'] -$updateData['platform_fee'] - $updateData['package_charge'] -  $updateData['coupon_cost'] - $updateData['actual_db_charge']  ) ;
	        // if store has FO -> Calculate FO AMOUNT else 0 for the order.
	        if(!empty($userInfo) && !empty($storeInfo['franchise_id'])){
	     
	             $foId = $storeInfo['franchise_id'];
	             $foAmount = $foChargesCost *  ($userInfo['fo_share']/100) ;
	             
	              // To User
                            // $ouInfo =  $requestOrderModel->getUserTokens($foId,"");
                            //     if(!empty($ouInfo)){
                            //         $this->fcm_notification($ouInfo->notification_token,"EatProtein Orders","Your order placed successfuly","","", $ouInfo->os_type,"");
                            //     }
                           
	   
	    
	        }
	  
	
	        $updateData['final_app_amount'] = $foChargesCost - $foAmount;
	        $updateData['fo_id'] =$foId;
	        $updateData['order_id'] =$orderId;
	        $updateData['dated'] = $orderInfo['dated']; 
	        $updateData['order_amount'] = $orderInfo['total_roundoff'];
	        $updateData['fo_payment'] = $foAmount;
	        $updateData['app_payment'] = $foConfigData->appShare;
	        $updateData['store_id'] =$storeId; 
	        $updateData['store_payment'] = $storeOrderInfo['store_price']+$storeOrderInfo['tax'] - $foConfigData->appShare - $foConfigData->couponCost;
	       //  BK.. ignore $updateData['store_payment'] = $storeOrderInfo['items_price']+$storeOrderInfo['tax'] - $foConfigData->appShare - $foConfigData->couponCost;
	        $updateData['db_id'] = "";
	        
	       $insertId = $foReqModel->insert($updateData);
	 //   return	$this->publisResult(false,$storeOrderInfo,BaseController::HTTP_OK,BaseController::HTTP_OK,BaseController::HTTP_OK);	 
	    
	}
	
// 	public function updatePaymentShare($orderId,$storeOrderId,$storeId,$dbId){
	    
// 	   $reqModel = model('App\Models\PaymentModel');
// 	   $dbReqModel = model('App\Models\DbPaymentModel');
// 	   $foReqModel = model('App\Models\FoPaymentModel'); 
// 	   $storeReqModel = model('App\Models\StorePaymentModel');
// 	   $reqStoreModel = model('App\Models\StoreModel');
// 	   $userModel = model('App\Models\UserModel');
	  
// 	   $requestOrderModel = model('App\Models\OrderModel');
// 	   $reqStorOrderModel = model('App\Models\OrderStoreModel');
	     
// 	   $orderInfo =   $requestOrderModel->find($orderId);
// 	   $storeOrderInfo =   $reqStorOrderModel->find($storeOrderId);
	     
// 	   $appShare = $requestOrderModel->getStoreOrderAppShare($storeId,$orderId);    //->where('dated',$orderInfo['dated'])->find();
	  
	   
// //         // FETCH FO % from Store
// // 	   $storeInfo = $reqStoreModel->find($storeId);
// // 	   $userInfo = $userModel->find($storeInfo['franchise_id']);
	   
// // 	  // if store has FO -> Calculate FO AMOUNT else 0 for the order.
// // 	   if(!empty($userInfo) && !empty($storeInfo['franchise_id'])){
// // 	       //$foShare = $foReqModel->where('fo_id',$storeInfo['franchise_id'])->where('dated',$orderInfo['dated'])->find();
	       
// // 	   //   $this->updateFoPaymentShare($foReqModel,$storeInfo,$orderInfo,$userInfo,$storeOrderInfo,$appShare->appShareTotal,$appShare->appShareTotal *  $userInfo['fo_share']/100);
	       
// // 	   }
	  
	  
//       $this->updateDbPaymentShare($dbReqModel,$orderInfo,$storeOrderInfo,$dbId,$storeInfo);
	  
// 	   $this->updateStorePaymentShare($storeId,$storeReqModel,$orderInfo,$storeOrderInfo,$storeInfo);
	        
// 	   // $this->publisResult(false,array("appShare" => $appShare->appShareTotal, "fo_share"=> $userInfo['fo_share'],"fo_amount"=> $appShare->appShareTotal *  $userInfo['fo_share']/100 ),BaseController::HTTP_OK,BaseController::HTTP_OK,BaseController::HTTP_OK);
	   
	   
	    
// 	}
	
	
	public function updateStorePaymentShare($storeId,$foData){
	     $updateData = array();
	     $storeReqModel = model('App\Models\StorePaymentModel');
	    $storeShare = $storeReqModel->where('store_id',$storeId)->where('dated',$foData['dated'])->first();
	    
	   if(!empty($storeShare)){
	         
	        $updateData['orders_count'] = $storeShare['orders_count']+1 ;
	        $updateData['orders_amount'] = $storeShare['orders_amount']  + $foData['order_amount'];
	        $updateData['fo_payment'] = 0;
	        $updateData['app_payment'] = $storeShare['app_payment'] + $foData['total_app_share'];
	        $updateData['store_payment'] = $storeShare['store_payment'] +$foData['store_payment'];
	        
	        $insertId = $storeReqModel->update($storeShare['id'], $updateData);
	   }else{
	        $updateData['store_id'] =$storeId;
	        $updateData['dated'] = $foData['dated']; 
	        $updateData['orders_count'] = 1 ;
	        $updateData['orders_amount'] = $foData['order_amount'];
	        $updateData['fo_payment'] = 0;
	        $updateData['app_payment'] = $foData['total_app_share'];
	        $updateData['store_payment'] = $foData['store_payment'];
	        
	        $insertId = $storeReqModel->insert($updateData);
	       
	   }
	   
	 //  $this->publisResult(false,$storeShare,BaseController::HTTP_OK,BaseController::HTTP_OK,BaseController::HTTP_OK);
	}
	
// 	public function updateFoPaymentShare($foReqModel,$storeInfo,$orderInfo,$userInfo,$storeOrderInfo,$appShare,$foPayment){
// 	      $updateData = array();
// 	      $foShare = $foReqModel->where('fo_id',$storeInfo['franchise_id'])->where('dated',$orderInfo['dated'])->find();
	      
// 	       if(!empty($storeShare)){
	         
// 	        $updateData['orders_count'] = $foShare['orders_count']+1 ;
// 	        $updateData['orders_amount'] = $foShare['orders_amount']  + $orderInfo['total_roundoff'];
// 	        $updateData['fo_payment'] =$foShare['fo_payment'] + $foPayment;
// 	        $updateData['app_payment'] = $foShare['app_payment'] + $appShare;
// 	       $updateData['store_payment'] = $foShare['store_payment'] +$storeOrderInfo['store_price'];
	        
// 	        $insertId = $foReqModel->update($foShare['id'], $updateData);
// 	   }else{
// 	        $updateData['fo_id'] =$userInfo['id'];
// 	        $updateData['dated'] = $orderInfo['dated']; 
// 	        $updateData['orders_count'] = 1 ;
// 	        $updateData['orders_amount'] = $orderInfo['total_roundoff'];
// 	        $updateData['fo_payment'] = $foPayment;
// 	        $updateData['app_payment'] = $appShare;
// 	        $updateData['store_payment'] = $storeOrderInfo['store_price'];
	        
// 	        $insertId = $foReqModel->insert($updateData);
	       
// 	   }
// 	}
	
	public function updateDbPaymentShare($dbId,$foData){
	    $dbReqModel = model('App\Models\DbPaymentModel');
	    $dbShare = $dbReqModel->where('db_id',$dbId)->where('dated',$foData['dated'])->first();
	    $updateData = array();
	    
	   if(!empty($dbShare)){
	      
	        $updateData['orders_count'] = $dbShare['orders_count']+1 ;
	        $updateData['orders_amount'] = $dbShare['orders_amount']  + $foData['order_amount'];
	        $updateData['fo_payment'] = 0;
	        $updateData['app_payment'] = $dbShare['orders_amount']+ $foData['total_app_share'];
	        $updateData['store_payment'] = $dbShare['store_payment'] +$foData['store_payment'];
	        $updateData['delivery_charges'] = $dbShare['delivery_charges'] +$foData['actual_db_charge'];
	        
	        $insertId = $dbReqModel->update($dbShare['id'], $updateData);
	   }else{
	        $updateData['db_id'] =$dbId;
	        $updateData['dated'] =  $foData['dated'];  
	        $updateData['orders_count'] = 1 ;
	        $updateData['orders_amount'] =$foData['order_amount'];
	        $updateData['fo_payment'] = 0;
	        $updateData['app_payment'] = $foData['total_app_share'];
	        $updateData['store_payment'] = $foData['store_payment'];
	        $updateData['delivery_charges'] = $foData['actual_db_charge'];
	        
	        
	        $insertId = $dbReqModel->insert($updateData);
	       
	   }
	}
	
	public function updateAppPaymentShare($orderId,$storeOrderId,$storeId,$dbId){
	     $foReqModel = model('App\Models\FoPaymentModel'); 
	     $foData = $foReqModel->where('order_id',$orderId)->first();
	     
	     if(!empty($foData)){
	        $updateData = array();
	        $updateData['status'] = 'ORDER_PROCESSED';
	        $updateData['db_id'] = $dbId;
	        $foReqModel->update($foData['id'], $updateData);
	        $this->updateStorePaymentShare($storeId,$foData);
	        $this->updateDbPaymentShare($dbId,$foData);
	     }
	    //    return	$this->publisResult(false,$foData,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	  
	}
	
	
	
	public function updateOrder(){
	    
	   	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
	   
	    $orderId =$input['orderId'];
	    $dbId =$input['dbId']??0;
	    $updatedBy =$input['updatedBy']??0;
	    $userId = $input['userId'];
	    $status = $input['status'];
	    $statusText = $input['statusText']??"";
	    $notes = $input['notes']??"";
	    
	    $requestModel = model('App\Models\OrderModel');
	    $reqStoreModel = model('App\Models\OrderStoreModel');
	    $reqLogModel = model('App\Models\OrderLogModel');
	    
	    $updateData = array();
	    $updateData["order_status"] = $status;
	    
	    $requestModel->update($orderId, $updateData);
	    
	   
	    $oStores =  $requestModel->getOrderStores($orderId);
		
		// Need to validate Logic- BK.   if order have multiple stores and updating one store Order.
		foreach($oStores as $oStore){
		    
		    $osData = array();
	        $osData["status"] =$status;
	        
	        if(!empty($dbId) && strcmp($status, "2") == 0){
	            $osData["assigned_boy_id"] =$dbId;
	        }
	        
	        if(!empty($updatedBy) && strcmp($status, "1") == 0){
	            $osData["accepted_manager_id"] =$updatedBy;
	        }
	     
	        $reqStoreModel->update($oStore->id,$osData);
		    
		   $storeLog = array();
           $storeLog['order_id'] = $orderId;
           $storeLog['store_id'] = $oStore->store_id;
           $storeLog['status'] = $status;
           $storeLog['status_text'] = $statusText;
           $storeLog['updated_by'] = $updatedBy;
           $storeLog['notes'] = $notes;
           $reqLogModel->insert($storeLog);
           
          // !empty($updatedBy) && 
           if(strcmp($status, "4") == 0){
             $this->updateAppPaymentShare($orderId,$oStore->id,$oStore->store_id,$oStore->assigned_boy_id); // -BK payment logic. NEED TO VALIDATE IN LIVE.
           }
           
           
           if(!empty($dbId) && strcmp($status, "2") == 0){
		    // To DB
            $ouInfo = $requestModel->getUserTokens($dbId,"");
            if(!empty($ouInfo)){
                $this->fcm_notification($ouInfo->notification_token,"EatProtein Orders","New order assigned to you.",$orderId,"", $ouInfo->os_type,$oStore->store_id);
            }
		 }
							     
		}
		
		 
		 
		 $ouInfo = $requestModel->getUserTokens($userId,"");
            if(!empty($ouInfo)){
                $this->fcm_notification($ouInfo->notification_token,"EatProtein Orders",$statusText,$orderId,"", $ouInfo->os_type,"");
            }
	    
        return $this->publisResult(true,$updateData,"Order Updated Successfully.",BaseController::HTTP_OK,BaseController::HTTP_OK);
       }else{
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
    
       }
	    
	}
	
	
	
	public function list(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
            $userId = $this->request->getVar('userId');
            $status = $this->request->getVar('status');
           $fromDate = $this->request->getVar('fromDate')??"";
            $toDate = $this->request->getVar('toDate')??"";
             $area = $this->request->getVar('area')??"";
             $storeId = $this->request->getVar('storeId')??"";
             $frId = $this->request->getVar('frId')??"";

			$requestModel = model('App\Models\OrderModel');
			$list = $requestModel->getList($limit,$offset,$userId,$status,$fromDate,$toDate,$area,$storeId,$frId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
		public function storeOrdersCount(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
            $storeId = $this->request->getVar('storeId');
            $range = $this->request->getVar('range');
            $startDate = $this->request->getVar('startDate');
            $endDate = $this->request->getVar('endDate');
            
            $reqStoreModel = model('App\Models\OrderModel');
	        
	        
	
			$roCount = $reqStoreModel->getOrdersCount($storeId,$range,$startDate,$endDate,"0");
			$aoCount = $reqStoreModel->getOrdersCount($storeId,$range,$startDate,$endDate,"1");
			$soCount = $reqStoreModel->getOrdersCount($storeId,$range,$startDate,$endDate,"3");
			$doCount = $reqStoreModel->getOrdersCount($storeId,$range,$startDate,$endDate,"4");
			$coCount = $reqStoreModel->getOrdersCount($storeId,$range,$startDate,$endDate,"6");
			
			
			$ordersCount = array("received"=>$roCount,"accepted"=>$aoCount,"shipped"=>$soCount,"delivered"=>$doCount,"cancelled"=>$coCount);
		
		//	if(!empty($roCount)){
			 
				return $this->publisResult(true,$ordersCount,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
// 			}else{
// 				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
// 			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function storeOrders(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
			$limit = $this->request->getVar('limit'); 
			$offset = $this->request->getVar('offset');
            $storeId = $this->request->getVar('storeId');
            $assignedId = $this->request->getVar('assignedId');
            $status = $this->request->getVar('status');
            $startDate = $this->request->getVar('startDate');
            $endDate = $this->request->getVar('endDate');
           

            $reqStoreModel = model('App\Models\OrderStoreModel');
	
	
			$list = $reqStoreModel->getList($limit,$offset,$storeId,$assignedId,$status,$startDate,$endDate);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function orderInfo(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
            $orderId = $this->request->getVar('orderId');
	        
			$requestModel = model('App\Models\OrderModel');
			$list = $requestModel->getOrderInfo($orderId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
		public function getStoresOrderItems(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
            $orderId = $this->request->getVar('orderId');
            $storeId = $this->request->getVar('storeId');
	        
			$requestModel = model('App\Models\OrderModel');
			$list = $requestModel->getStoresOrderItems($orderId,$storeId);
		
			if(!empty($list)){
			 
				return $this->publisResult(true,$list,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			}else{
				return $this->publisResult(true,null,BaseController::NO_RECORDS,BaseController::HTTP_OK,BaseController::HTTP_NO_CONTENT);	 
			}
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	
	public function userInprogressOrderCount(){
	    
	    if($this->checkRequestMethod(BaseController::REQ_GET)){
    	    
    	    
    	    $userId = $this->request->getVar('userId');
    	    $requestModel = model('App\Models\OrderModel');
    	    $orderData = $requestModel->userInprogressOrderCount($userId);
	        
            return $this->publisResult(true,$orderData,"Order Info.",BaseController::HTTP_OK,BaseController::HTTP_OK);

	   }else{
        return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
        }
	   
	}	
	
// public function sendNotification(){

// 		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
// 		`
         
            
// 	       $data =  $this->fcm_notification("cEGv30teQ152xaxeP4yRPZ:APA91bFlcyHvZ7RfglGsK8IRX52Zvp2ryn5z4YduYjeF9uPymqoUBh_Tt_0QSZiRQ6YiFBOW8LpZgmRTFWqdldv99yv90BG4onZarntYRlyzZ9ZnlxiVnwRCZ7PtzI22fjdJsk2OmrxH","Order Request","body","49", "3","ANDROID","4");
			
// 			  	return $this->publisResult($this->getAuthToken(),$data,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
// 		} else{
	        
//             return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
// 	    }
// 	}
// }
	
	public function fcm_notification($token_id,$title,$comment,$id,$stoId, $osType,$storeId) {
       
      
//Azaad

    $firebase = new Firebase();
	

//$messaging = $firebase->messaging();
   // $firestore = $firebase->getFirestore();
$messaging  = $firebase->getMessaging();



//$token_id = 'eic7beCgQyOFg5hi-H3G_a:APA91bG4rfbh2YIPKcjFRc5mLH3xO9t-1nO0PSmHFGCWvIY5J4E66BETn2wd6qAV3apIz4xxok6LTVhQKBWwtwI66QXF4st03xt-rk_rohDpFFznX-9Pet0';



$message = CloudMessage::fromArray([
    'token' => $token_id,
    'notification' => array(
		'title' => $title,
		'body' => $comment,
	),
    'data' => [], // optional
]);

$result = $messaging->send($message);

//End Azaad
	}
  
  
  	/* public function fcm_notification_bulk($token_ids,$title,$status,$comment,$id) {
       
      
	$key ='AAAAUjFyT8I:APA91bFBa-fakE5UuEvpi6QrOrd684mi0r5gSab31PgjWVrOD1kOrioz7hfFxaoqLudDGYhpTZsWd_-Fv8tEAw_jGFDcduAUIdr471CA2cifDsKQX6YBKToEUUlWvDEiHOcf2uI4og-9';
	$msg = array
	(
		'message' 	=> $comment,
		'title'		=> $title,
		'status_name'=>$status,
		'app_message_type'=>'COMPLAINTS',
		'respectiveId' => $id
	);
	
	$fields = array
	(
		'registration_ids' 	=> array($token_ids),
		'data'			=> $msg
	);
	 
	$headers = array
	(
		'Authorization: key='.$key,
		'Content-Type: application/json'
	);
	
	 
	$ch = curl_init();

	curl_setopt( $ch,CURLOPT_URL, 'https://fcm.googleapis.com/fcm/send' );
	curl_setopt($ch, CURLOPT_POST, true);
	curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
	curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
	$result = curl_exec($ch);
	if ($result === FALSE) {
		echo "here";
		die('FCM Send Error: ' . curl_error($ch));
	
	    
	}

echo "done";
    
	curl_close($ch);
	//	return $result;
	}
  */
  
  
  	public function sendMailTest(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			$requestModel = model('App\Models\StoreModel');
			$data = $requestModel->find(1);
			$response = $this->sendMail(json_encode($data['name']),json_encode($data['location_name']));
		
			 
				return $this->publisResult(true,$response,BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);

		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
  
//   public function sendMail($storeName,$locationName)
// {
//     $email = \Config\Services::email();

//     $email->initialize([
//         'SMTPHost' => 'smtp.gmail.com',
//         'SMTPPort' => 587,
//         'SMTPUser' => 'eatprotein.offl@gmail.com',
//         'SMTPPass' => 'ezcb nhkc akoz cryd',
//         'SMTPCrypto' => 'tls',
//         'protocol' => 'smtp',
//         'mailType' => 'html',
//         'mailPath' => '/usr/sbin/sendmail',
//         'SMTPAuth' => true,
//         'fromEmail' => 'eatprotein.offl@gmail.com',
//         'fromName' => 'Eat Protein',
//         'subject' => 'Eat Protein Orders',
//     ]);
    
    	
    	
    

//   $email->setTo('anushadavuluri83@gmail.com,grocesmart.official@gmail.com,support@eatprotein.in,eatprotein.offl@gmail.com');
//     $email->setMessage('New Order Received to store : '.$storeName.' - '.$locationName);

//     $response = $email->send();

//  //    $response ? log_message("error", "Email has been sent") : log_message("error", $email->printDebugger());

//     return $response;

// }



//second change

// public function sendMail($storeName, $locationName, $items)
// {
//     $email = \Config\Services::email();

//     $email->initialize([
//         'SMTPHost'   => 'smtp.gmail.com',
//         'SMTPPort'   => 587,
//         'SMTPUser'   => 'eatprotein.offl@gmail.com',
//         'SMTPPass'   => 'ezcb nhkc akoz cryd',
//         'SMTPCrypto' => 'tls',
//         'protocol'   => 'smtp',
//         'mailType'   => 'html',
//         'SMTPAuth'   => true,
//     ]);

//     // =========================
//     // BUILD ITEMS TABLE
//     // =========================
//     $itemsHtml = "";

//     foreach ($items as $item) {
//         $name     = $item['product_name'] ?? '';
//         $qty      = $item['quantity'] ?? 0;
//         $price    = $item['price'] ?? 0;

//         $itemsHtml .= "
//             <tr>
//                 <td>{$name}</td>
//                 <td>{$qty}</td>
//                 <td>₹{$price}</td>
//             </tr>
//         ";
//     }

//     // =========================
//     // EMAIL BODY
//     // =========================
//     $message = "
//         <h2>New Order Received</h2>

//         <p><b>Store:</b> {$storeName}</p>
//         <p><b>Location:</b> {$locationName}</p>

//         <h3>Ordered Items:</h3>

//         <table border='1' cellpadding='10' cellspacing='0'>
//             <tr>
//                 <th>Product</th>
//                 <th>Quantity</th>
//                 <th>Price</th>
//             </tr>
//             {$itemsHtml}
//         </table>
//     ";

//     $email->setFrom('eatprotein.offl@gmail.com', 'EatProtein');
//     $email->setTo('anushadavuluri83@gmail.com,grocesmart.official@gmail.com,support@eatprotein.in,eatprotein.offl@gmail.com,bhavanisurapaneni499@gmail.com');

//     $email->setSubject('New Order Received');
//     $email->setMessage($message);

//     if (!$email->send()) {
//         print_r($email->printDebugger(['headers']));
//     }
// }
  
public function sendMail($storeName, $locationName, $items, $customerName = '', $customerPhone = '', $customerEmail = '', $customerAddress = '', $orderId = '')
{
    $email = \Config\Services::email();

    $email->initialize([
        'SMTPHost'   => 'smtp.gmail.com',
        'SMTPPort'   => 587,
        'SMTPUser'   => 'eatprotein.offl@gmail.com',
        'SMTPPass'   => 'ezcb nhkc akoz cryd',
        'SMTPCrypto' => 'tls',
        'protocol'   => 'smtp',
        'mailType'   => 'html',
        'SMTPAuth'   => true,
    ]);

    // =========================
    // BUILD ITEMS TABLE + CALCULATE TOTAL
    // =========================
    $itemsHtml = "";
    $totalAmount = 0;
    $orderIdHtml = htmlspecialchars(
        (string) $orderId,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
        );

    foreach ($items as $item) {
        $name  = $item['product_name'] ?? '';
        $qty   = $item['quantity'] ?? 0;
        $offerPrice = (float) ($item['offer_price'] ?? 0);
        $price = $offerPrice > 0
            ? $offerPrice
            : (float) ($item['price'] ?? 0);
        $lineTotal = $qty * $price;
        $totalAmount += $lineTotal;

        $itemsHtml .= "
            <tr>
                <td>{$name}</td>
                <td>{$qty}</td>
                <td>₹{$price}</td>
                <td>₹{$lineTotal}</td>
            </tr>
        ";
    }

    // =========================
    // EMAIL BODY
    // =========================
    $message = "
    <h2>New Order Received</h2>
    <p><b>Order ID:</b> #{$orderIdHtml}</p>

        <p><b>Store:</b> {$storeName}</p>
        <p><b>Location:</b> {$locationName}</p>

        <h3>Customer Details:</h3>
        <p><b>Name:</b> {$customerName}</p>
        <p><b>Phone:</b> {$customerPhone}</p>
        <p><b>Email:</b> {$customerEmail}</p>
        <p><b>Delivery Address:</b> {$customerAddress}</p>

        <h3>Ordered Items:</h3>

        <table border='1' cellpadding='10' cellspacing='0'>
            <tr>
                <th>Product</th>
                <th>Quantity</th>
                <th>Price</th>
                <th>Subtotal</th>
            </tr>
            {$itemsHtml}
        </table>

        <h3>Total Amount: ₹{$totalAmount}</h3>
    ";

    $email->setFrom('eatprotein.offl@gmail.com', 'EatProtein');
    $email->setTo('support@eatprotein.in,eatprotein.offl@gmail.com,bhavanisurapaneni499@gmail.com, gk.svgk@gmail.com');

    $email->setSubject('New Order Received - #' . $orderId);
    $email->setMessage($message);

    if (!$email->send()) {
        $debug = $email->printDebugger(['headers']);
        log_message('error', $debug);
    }
}



   public function capturePayment($paymentId,$amount){

	     $api = new Api('rzp_live_VGBQk5lWdJps4c', 'fsHlutKYOrdO1KjiOVQDYL7E');
	     $total = $amount*100; 
	     $api->payment->fetch($paymentId)->capture(array('amount'=>$total,'currency' => 'INR'));
	
	}
}
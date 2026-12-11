<?php  namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\API\ResponseTrait;
use App\Models\CityModel;

use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use Exception;
use ReflectionException;
 
class Order extends BaseController
{
      
      	public function cartTotal(){
	
	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
	     
	     $requestModel = model('App\Models\OrderModel');
	     $reqCartModel = model('App\Models\CartModel');
	  
	     
	 
					$cId="";
					$cType="";
					
					
					if(!empty($input['cId'])){
							$cId = $input['cId'];   
					}
					
					if(!empty($input['cType'])){
							$cType = $input['cType'];   
					}
				
					
					
					if(!empty($input['userId'])){
						
						
						$data['user_id'] = $input['userId'];   
						
						$priceData =  $reqCartModel->getCartTotalWithoutCoupon($input['userId'],$cId,$cType);
			
						
					}
					
                         
                 
				 return $this->publisResult(true,$priceData,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			
    		    
    		    
			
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
					
					
					if(!empty($input['cId'])){
							$cId = $input['cId'];   
					}
					
					if(!empty($input['cType'])){
							$cType = $input['cType'];   
					}
				
					
					
					if(!empty($input['userId'])){
						
						
						$data['user_id'] = $input['userId'];   
						
						$priceData =  $requestModel->getCartTotalWithoutCoupon($input['userId'],$cId,$cType);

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
							   
							   
							   //Payment & Settlements NOT USED HERE.
							 //  $psData = [];
							 //  $psData['order_id'] = $insert_id;
							   
							   //Save Order Stores
							 $cartStores =  $requestModel->getCartStores($input['userId']);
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
							    
							    
                                $stoId = $reqStoreModel->insert($storeData);
                                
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
							     $itemData['f_share'] = $cartitem->fShare;
							     $itemData['store_amount'] = $cartitem->itemTotal - ($cartitem->appShare + $cartitem->fShare);
							    
                                $reqItemsModel->insert($itemData);
                            }
                           
                           //delete Cart Items
                           $cartRequestModel = model('App\Models\CartModel');
                           $cartRequestModel->where('user_id', $input['userId'])->delete();
                           
                           
                           // To User
                            $ouInfo = $requestModel->getUserTokens($input['userId'],"");
                                if(!empty($ouInfo)){
                                    $this->fcm_notification($ouInfo->notification_token,"EatProtein Orders","Your order placed successfuly",$insert_id,$stoId, $ouInfo->os_type,"");
                                }
                           
                           // To Admin
                            $auInfo = $requestModel->getAdminTokens(); 
                            if(!empty($auInfo)){
                                    $this->fcm_notification($auInfo->notification_token,"EatpPotein Orders","New Order Request.",$insert_id,$stoId, $auInfo->os_type,"");
                                }
                                
                         
                         
                 
				 return $this->publisResult(true,$data,BaseController::RECORD_CREATED_UPDATED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
			
    		    
    		    
			
	    }else{
	        
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }

	}
	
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
	   
	    $requestModel = model('App\Models\OrderModel');
	   	$priceData =  $requestModel->getCartTotalWithoutCoupon($userId,$cId,$cType);
	   
	    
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
	    
	   	if($this->checkRequestMethod(BaseController::REQ_POST) && $this->request->getJSON()){
	    
	     $input = json_decode($this->request->getBody(), true);
	   
	    $orderId =$input['orderId'];
	    $storeId =$input['storeId'];
	    
	    $this->updatePaymentShare($orderId,$storeId);
	   
       }else{
            return	$this->publisResult(false,null,BaseController::ERROR_FORM_FIELDS_REQUIRED,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
    
       }
	    
	}
	
	public function updatePaymentShare($orderId,$storeId){
	    
	     $reqModel = model('App\Models\PaymentModel');
	     
	     
	    $priceShare = $reqModel->where('store_id',$storeId)->where('dated',date('Y-m-d'))->find();
	    
	    $this->publisResult(false,$priceShare,BaseController::HTTP_OK,BaseController::HTTP_OK,BaseController::HTTP_OK);
	    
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
           
           if(!empty($updatedBy) && strcmp($status, "1") == 0){
            // $this->updatePaymentShare($orderId,$oStore->store_id); // -BK payment logic.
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
            // $startDate = $this->request->getVar('startDate');
            // $endDate = $this->request->getVar('endDate');
            

			$requestModel = model('App\Models\OrderModel');
			$list = $requestModel->getList($limit,$offset,$userId,$status);
		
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
	
public function sendNotification(){

		if($this->checkRequestMethod(BaseController::REQ_GET)){
			
		
         
            
	       $data =  $this->fcm_notification("fuHfpTvqQguyZcXBuoQcFX:APA91bGOvIi_gzlEZhq59P9twcODlHu3F9roqFCtC7JNXer_S7rweAhcVdQTCw-xPMVFETY1ARVDkhTQ2F3aNbhxkot92-rEClTTqTqit1W3nhNLKaph4pFb79Bj4p48jstxwejUSy--","Order Request","body","49", "3","ANDROID","4");
			
			  	return $this->publisResult(true,"here",BaseController::RECORD_RETRIVED_SUCCESS,BaseController::HTTP_OK,BaseController::HTTP_OK);
		} else{
	        
            return	$this->publisResult(false,null,BaseController::NO_RECORDS,BaseController::HTTP_BAD_REQUEST,BaseController::HTTP_BAD_REQUEST);	 
            
	    }
	}
	
	public function fcm_notification($token_id,$title,$comment,$id,$stoId, $osType,$storeId) {
       
      
	$key ='AAAA0nrA8FY:APA91bFNyizcqb-_sq9S2KLP5YFtusKl1m_HR7ovvk9O0mDBZpeXKzedRsCOFUUOmi6uswJBWPMYq_xg4p4B1kprDJ8ztk5-wI2JGMQAOdCTE1DTEh8EoMs4cGXdeYMl2FT2SE8Q2XTg';
	$msg = array
	(
		
		'title'		=> $title,
		'app_message_type'=>'order',
		'id' => $id,
		'content' 	=> $comment,
		'text' => $comment,
		'sound'=>'default',
		'badge'=>'1',
		'storeOrderId'=>$stoId,
		'storeId'=>$storeId
		
	);
 
 
 
	$fields;
	if($osType == "ANDROID") {
	    $fields = array(
	        'registration_ids' => array($token_id),
	        'data' => $msg
	        );
	}
	else {
	    $fields = array(
	        'to'=> array($token_id),
	        'notification' => $msg,
	        'priority'=>'high'
	        );
	}
	 
	$headers = array
	(
		'Authorization: key='. $key,
		'Content-Type: application/json'
	);
	

 
 //Send the request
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
		die('FCM Send Error: ' . curl_error($ch));
	}

	curl_close($ch);
	//	return $result;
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
	
}
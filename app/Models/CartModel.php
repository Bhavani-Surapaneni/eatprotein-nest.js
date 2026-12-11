<?php namespace App\Models;

use CodeIgniter\Model;


class CartModel extends Model{
    
  protected $table = 'user_cart';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['store_id','user_id','product_id','price_id','quantity','selected_date','selected_slot'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($limit,$offset,$userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_cart uc');
        
    $builder->join('product_nutrition p', 'p.id = uc.product_id', 'left');
    $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');
    $builder->join('store s', 's.id = uc.store_id', 'left');
   $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = p.id", 'left');
   
    $builder->select("s.time_slot,s.name as storeName,s.id as storeId,s.image_path as storeImage,uc.selected_date,uc.selected_slot,uc.id as cartId,p.id as productId,uc.price_id,uc.quantity as cartQuantity,(CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END) as itemTotal,(CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END) as itemCost, (pp.price*uc.quantity) as itemQtyPrice,
p.product_name as name,p.description,p.image_path,pp.quantity as productQuantity,pp.price,pp.offer,pp.offer_price,pp.c_gst,pp.s_gst,(CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END) as taxTotal,pp.measure,pp.qty,pp.max_quantity,pp.max_measure,p.subcategory_id,p.category_id, IFNULL(pi.image_path,'') as productImage"); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    return $result;
}


 public function getCouponList($limit,$offset,$userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_coupon uc');
        
  
    $builder->select('uc.*'); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    return $result;
}



public function getItem($cartId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_cart uc');
        
    $builder->join('product_nutrition p', 'p.id = uc.product_id', 'left');
    $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');

    $builder->select('uc.selected_date,uc.selected_slot,uc.id as cartId,p.id as productId,uc.price_id,uc.quantity as cartQuantity,(CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END) as itemTotal,p.product_name,p.description,p.image_path,pp.quantity as productQuantity,pp.price,pp.offer,pp.offer_price,pp.c_gst,pp.s_gst'); 
    
    if(!empty($cartId)){
        $builder->where('uc.id',$cartId);  
    }
    
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      return strval($result[0]->itemTotal);
    }
    return strval("0");
}

public function getCount($userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_cart uc');
    
    $result=""; 
   
    if(!empty($userId))
    {
      $result = $builder->where('uc.user_id',$userId)->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    }
    
    return $result;
}


public function getStoreCount($userId){
      
    
    $db = \Config\Database::connect();

    $builder = $db->table('user_cart uc');
    
    $result=""; 
   
    if(!empty($userId))
    {
      $builder->select('uc.store_id, s.name as storeName,s.delivery_time,s.city as storeCity'); 
       $builder->join('store s', 's.id = uc.store_id', 'left');
      $builder->distinct();
      $builder->where('uc.user_id',$userId); //->countAllResults();
        $query = $builder->get();
      if($builder->countAll() > 0){
         $result = $query->getResult();
         
      }
      
       if(!empty($result)){
        //return $result[0]->store_id;
        return $result[0];
        }
    }
    
    return $result;
}

public function getCoupon($userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_coupon uc');
        
    $builder->select('uc.*'); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }

   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    if(!empty($result)){
        return $result[0];
    }
    return null;
}

public function getCouponById($id){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_coupon uc');
        
    $builder->select('uc.*'); 
    
    if(!empty($id)){
        $builder->where('uc.id',$id);  
    }

   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    if(!empty($result)){
        return $result[0];
    }
    return null;
}

public function getPromoCode($code,$userId){
      
     
    $db = \Config\Database::connect();

     $builder = $db->table('promocode uc');
     
     $phone= $this->getOrderUserPhone($userId);
     

    
      $builder->join('user_promocode up', 'up.promo_id = uc.id', 'left');
    //   $builder->where("(CASE WHEN uc.unique_user='YES' THEN NOT EXISTS(SELECT * from user_promocode WHERE (promo_id=uc.id and user_id=$userId) OR (promo_id=uc.id and user_phone=$phone)) END)");
   
    $builder->where("(CASE WHEN uc.unique_user='YES' THEN NOT EXISTS(SELECT * from user_promocode WHERE (promo_id=uc.id and user_id=$userId) OR (user_phone=$phone AND promo_id=uc.id)) ELSE uc.unique_user='NO' END)");
    
    $builder->select('uc.*'); 
    
    if(!empty($code)){
        $builder->where('uc.code',$code);  
    }

   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    if(!empty($result)){
        return $result[0];
    }
    return null;
}

public function getPromoCodeList($userId,$storeId,$location){//,$storeId
      
        $result = array();
        $storeList= array();
        $locationList = array();
       $allList = $this->getAllPromocodeList($userId);
       
       if(!empty($storeId)){
            $storeList = $this->getStorePromocodeList($userId,$storeId);
       }
      
       
       if(!empty($location)){
           $locationList = $this->getLocationPromocodeList($userId,$location);
       }
       
    
       if(!empty($allList))  {
        //   for($i=0;$i<count($allList);$i++){
        //         $result[] = $allList[$i];  
        //     }
        
         foreach($allList as $item){
       
        $result[]=$item;
        
         }
          
       }  
       
       if(!empty($storeList))  {
           for($i=0;$i<count($storeList);$i++){
                $result[] = $storeList[$i];  
            }
          
       }  
       
       if(!empty($locationList))  {
           for($i=0;$i<count($locationList);$i++){
                $result[] = $locationList[$i];  
            }
          
       }  
     
        if(!empty($result)){
            return $result;
        }else{
            return null;
        }
}

public function getAllPromocodeList($userId){
    
    $db = \Config\Database::connect();

     $builder = $db->table('promocode uc');
     
     $phone= $this->getOrderUserPhone($userId);
     

    
      $builder->join('user_promocode up', 'up.promo_id = uc.id', 'left');
    //   $builder->where("(CASE WHEN uc.unique_user='YES' THEN NOT EXISTS(SELECT * from user_promocode WHERE (promo_id=uc.id and user_id=$userId) OR (promo_id=uc.id and user_phone=$phone)) END)");
    $builder->where("(CASE WHEN uc.unique_user='YES' THEN NOT EXISTS(SELECT * from user_promocode WHERE (promo_id=uc.id and user_id=$userId) OR (user_phone=$phone AND promo_id=uc.id)) ELSE uc.unique_user='NO' END)");
    
    $builder->select('uc.*'); 
    
    // if(!empty($code)){
    //     $builder->where('uc.code',$code);  
    // }
//  $builder->where('CURDATE() >= date(uc.start_date)'); 
//  $builder->where('date(uc.end_date) <= CURDATE()'); 
 
    // $builder->where("DATE_FORMAT(uc.start_date,'%Y-%m-%d') >=CURDATE()");
    // $builder->where("CURDATE()  <= DATE_FORMAT(uc.end_date,'%Y-%m-%d')");
               
    $builder->where('uc.type',"ALL");  
    $builder->groupBy('uc.id');
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    if(!empty($result)){
        return $result;
    }
    return null;
}

public function getStorePromocodeList($userId,$storeId){
    
    $db = \Config\Database::connect();

     $builder = $db->table('promocode uc');
     
     $phone= $this->getOrderUserPhone($userId);
     

    
      $builder->join('user_promocode up', 'up.promo_id = uc.id', 'left');
   //   $builder->where("(CASE WHEN uc.unique_user='YES' THEN NOT EXISTS(SELECT * from user_promocode WHERE (promo_id=uc.id and user_id=$userId) OR (promo_id=uc.id and user_phone=$phone)) END)");
    $builder->where("(CASE WHEN uc.unique_user='YES' THEN NOT EXISTS(SELECT * from user_promocode WHERE (promo_id=uc.id and user_id=$userId) OR (user_phone=$phone AND promo_id=uc.id)) ELSE uc.unique_user='NO' END)");
    
    $builder->select('uc.*'); 
    
    if(!empty($storeId)){
        $builder->where('uc.store_id',$storeId);  
    }

    $builder->where('uc.type',"STORE");  
    $builder->where('uc.end_date >= CURRENT_DATE');
     $builder->groupBy('uc.id');
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    if(!empty($result)){
        return $result;
    }
    return null;
}

public function getLocationPromocodeList($userId,$locationName){
    
    log_message('error','locationname->'.$locationName);
    
    $db = \Config\Database::connect();

     $builder = $db->table('promocode uc');
     
     $phone= $this->getOrderUserPhone($userId);
     
      $builder->join('user_promocode up', 'up.promo_id = uc.id', 'left');
    //  $builder->where("(CASE WHEN uc.unique_user='YES' THEN NOT EXISTS(SELECT * from user_promocode WHERE (promo_id=uc.id and user_id=$userId) OR (promo_id=uc.id and user_phone=$phone)) END)");
   
     $builder->where("(CASE WHEN uc.unique_user='YES' THEN NOT EXISTS(SELECT * from user_promocode WHERE (promo_id=uc.id and user_id=$userId) OR (user_phone=$phone AND promo_id=uc.id)) ELSE uc.unique_user='NO' END)");
    $builder->select('uc.*'); 
    
    if(!empty($locationName)){
        $builder->where('uc.location',$locationName);  
    }

    $builder->where('uc.type',"LOCATION");
     $builder->where('uc.end_date >= CURRENT_DATE');
     $builder->groupBy('uc.id');
    $query = $builder->get();
  
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    if(!empty($result)){
        return $result;
    }
    return null;
}

public function getCartTotal($userId){
      
    $db = \Config\Database::connect();

    $builder = $db->table('user_cart uc');
        
    $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');
   $refId = $this->getRefUser($userId);
     $coupon =  $this->getCoupon($userId);
    // if($this->isFirstOrder($userId) && !empty($refId)  &&  !$this->isCouponApplied($userId)){
    //   $bonus = $this->getRefBonus();
    //   $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)))";
    //  $builder->select("'FIRST' as cType, '$refId' as refById,'YES' as cApplied,(($totalRoundQuery * ($bonus->referral_percentage/100))) as cAmount,$bonus->referral_percentage as cPercent,$bonus->referral_percentage as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))) END)) as taxTotal,($totalRoundQuery - ROUND(($totalRoundQuery * ($bonus->referral_percentage/100)))) as totalRoundoff"); 

    // }else
    if(!empty($coupon)){
      $totalRoundQuery ="(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)))";
     $builder->select("'COUPON' as cType,'$refId' as refById,'YES' as cApplied,(($totalRoundQuery * ($coupon->percentage/100))) as cAmount,$coupon->percentage as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))) END)) as taxTotal,($totalRoundQuery - ROUND(($totalRoundQuery * ($coupon->percentage/100)))) as totalRoundoff"); 
   
    }else{
     $builder->select("'NA' as cType,'$refId' as refById,'NO' as cApplied,0 as cAmount,0 as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))) END)) as taxTotal,ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END))) as totalRoundoff"); 

    }

    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
     
    }
    return $result;
}


public function getCartStores($userId){
      
     
    $db = \Config\Database::connect();


    $sql ="SELECT SUM(delivery_charge) as deliveryCharges FROM store WHERE id IN (SELECT DISTINCT s.id FROM `user_cart` uc, store s WHERE uc.store_id=s.id AND uc.user_id=$userId GROUP BY s.id)"; 
    
    
    $query = $db->query($sql);
    $result = "";
     if($query->getResult() > 0)
    {
      $result = $query->getRow()->deliveryCharges;
    
    }
  
    return $result;
}


public function getCartBaseTotal($userId,$storeId){
      
  $db = \Config\Database::connect();

    $builder = $db->table('user_cart uc');
    //$builder->join('product_nutrition p', 'p.id = uc.product_id', 'left');
    $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');
    
    $totalRoundQuery ="(SUM((CASE WHEN pp.offer>0 THEN (pp.offer_price*uc.quantity) ELSE (pp.price*uc.quantity) END))) as cartBaseTotal";
    
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
     if(!empty($storeId)){
        $builder->where('uc.store_id',$storeId);  
    }
    
    
  $builder->select($totalRoundQuery); 
       
   
    
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getRow()->cartBaseTotal;
      return $result;
     
    }
    return "0";
}

public function freeDelveryLimit($userId,$storeId){
      
     
    $db = \Config\Database::connect();

    $sql ="SELECT SUM(free_delivery_min) as freeDelveryLimit FROM store WHERE id =$storeId"; 

    // $sql ="SELECT SUM(free_delivery_min) as freeDelveryLimit FROM store WHERE id IN (SELECT DISTINCT s.id FROM `user_cart` uc, store s WHERE uc.store_id=s.id AND uc.user_id=$userId GROUP BY s.id)"; 
    
    
    $query = $db->query($sql);
    $result = "";
     if($query->getResult() > 0)
    {
      $result = $query->getRow()->freeDelveryLimit;
    
    }
  
    return $result;
}

public function getPackageCharges($userId,$storeId,$couponId,$couponType){
     log_message('error','user->'.$userId.'--store->'.$storeId.'ctype->'.$couponType);
    
     $db = \Config\Database::connect();
     $builder = $db->table('user_cart uc');
     $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');
     $deliveryCharge = 0;
     $actualDeliveryCharge = 0;
     $cartBaseTotal =0;
     $freeDeliveryLimit = 100000;
     
     if(!empty($storeId)){
        $deliveryCharge =  $this->getCartStores($userId,$storeId);
        $cartBaseTotal = $this->getCartBaseTotal($userId,$storeId);
        $freeDeliveryLimit = $this->freeDelveryLimit($userId,$storeId);
     }
     
     $actualDeliveryCharge = $deliveryCharge;
     
       if(!empty($cartBaseTotal) && $cartBaseTotal<$freeDeliveryLimit){
         $deliveryCharge =0; 
      
    }
     
     if(empty($deliveryCharge)){
       $deliveryCharge =0; 
    }
    
    
    if(!empty($couponId) && strcmp($couponType, "coupon") == 0 )
    $coupon = $this->getCouponById($couponId);
    else  if(!empty($couponId) && strcmp($couponType, "promo") == 0 )
    $coupon = $this->getPromoCode($couponId,$userId);
    
     $totalStoreQuery ="SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END))";
    
       if(!empty($coupon) && strcmp($couponType, "coupon") == 0){
     
       
    $totalItemRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price))) ELSE ((uc.quantity*(pp.price))) END)))";
       
       $totalItemQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN (((pp.offer_price-(pp.offer_price* ($coupon->percentage/100)))*uc.quantity)) ELSE (((pp.price - (pp.price* ($coupon->percentage/100)) )*uc.quantity)) END)))";
       
        $appShareRound = "ROUND(SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*(pp.gsp_percentage/100)))) ELSE ((uc.quantity*(pp.price*(pp.gsp_percentage/100)))) END)))";
     
     $builder->select("$totalStoreQuery as storePayment,$totalItemRoundQuery as itemsCost, $appShareRound as appShare,$appShareRound * 3/100 as packageCharge, $appShareRound * 2/100 as platFormFee,'$deliveryCharge' as deliveryCharge , ($appShareRound - ($appShareRound * 3/100) - ($appShareRound * 2/100) - $deliveryCharge - ) as totalAppAmount,($appShareRound + ($appShareRound * 3/100) + ($appShareRound * 2/100) + $deliveryCharge ) as totalAppShare,pp.gsp_percentage");  
       
   
    }else if(!empty($coupon) && strcmp($couponType, "promo") == 0){
     
       
    $totalItemRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price))) ELSE ((uc.quantity*(pp.price))) END)))";
       
       $totalItemQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN (((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*uc.quantity)) ELSE (((pp.price - (pp.price* ($coupon->offer_percentage/100)) )*uc.quantity)) END)))";
       
        // $appShareRound = "ROUND(SUM((CASE WHEN pp.offer>0 THEN (((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*uc.quantity*(pp.gsp_percentage/100))) ELSE (((pp.price - (pp.price* ($coupon->offer_percentage/100)) )*uc.quantity*(pp.gsp_percentage/100))) END)))";
      $appShareRound = "ROUND(SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*(pp.gsp_percentage/100)))) ELSE ((uc.quantity*(pp.price*(pp.gsp_percentage/100)))) END)))";
     
     $builder->select("$totalStoreQuery as storePayment,$totalItemRoundQuery as itemsCost,$totalItemQueryWithCoupon as itemCostWithCoupon, $appShareRound-($totalItemRoundQuery-$totalItemQueryWithCoupon) as appShare,($totalItemRoundQuery-$totalItemQueryWithCoupon) as couponCost,$appShareRound * 3/100 as packageCharge, $appShareRound * 2/100 as platFormFee,'$deliveryCharge' as deliveryCharge , ($appShareRound - ($appShareRound * 3/100) - ($appShareRound * 2/100)- $deliveryCharge - ($totalItemRoundQuery-$totalItemQueryWithCoupon)) as totalAppAmount,($appShareRound + ($appShareRound * 3/100) + ($appShareRound * 2/100) + $deliveryCharge ) as totalAppShare,pp.gsp_percentage");  
        
    }else{
       
    
    // $totalItemRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price))) ELSE ((uc.quantity*(pp.price))) END)))";
    // $appShareRound = "ROUND(SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*(pp.gsp_percentage/100)))) ELSE ((uc.quantity*(pp.price*(pp.gsp_percentage/100)))) END)))";
    
       $totalItemRoundQuery ="SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price))) ELSE ((uc.quantity*(pp.price))) END))";
    $appShareRound = "SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.price*(pp.gsp_percentage/100)))) ELSE ((uc.quantity*(pp.price*(pp.gsp_percentage/100)))) END))";
     
     $builder->select("$totalStoreQuery as storePayment,$totalItemRoundQuery as itemsCost,0 as itemCostWithCoupon, $appShareRound as appShare, 0 as couponCost,$appShareRound * 3/100 as packageCharge, $appShareRound * 2/100 as platFormFee,'$deliveryCharge' as deliveryCharge , ($appShareRound - ($appShareRound * 3/100) - ($appShareRound * 2/100)- $deliveryCharge ) as totalAppAmount,($appShareRound + ($appShareRound * 3/100) + ($appShareRound * 2/100) + $deliveryCharge ) as totalAppShare,pp.gsp_percentage");  
        
    }
    
    $builder->where('uc.user_id',$userId); 
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
     
    }
    return $result;
}

public function getCartTotalWithoutCoupon($userId,$couponId,$couponType,$storeId){
    
    log_message('error','user1->'.$userId.'--store->'.$storeId.'ctype->'.$couponType.'couponId-->'.$couponId);
        
    $db = \Config\Database::connect();

    $builder = $db->table('user_cart uc');
        
    $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');
    $refId = $this->getRefUser($userId);
    $coupon;
    
    if(!empty($couponId) && strcmp($couponType, "coupon") == 0 )
    $coupon = $this->getCouponById($couponId);
    else  if(!empty($couponId) && strcmp($couponType, "promo") == 0 )
    $coupon = $this->getPromoCode($couponId,$userId);
     $deliveryCharge = 0;
     $actualDeliveryCharge = 0;
     $cartBaseTotal =0;
     $freeDeliveryLimit = 100000;
     $isStoreComplementaryAvailable = false;
     $storeComplementary;
     $platformFee = 6;
     
     if(!empty($storeId)){
        $deliveryCharge =  $this->getCartStores($userId,$storeId);
        $cartBaseTotal = $this->getCartBaseTotal($userId,$storeId);
        $freeDeliveryLimit = $this->freeDelveryLimit($userId,$storeId);
     }
     
     $actualDeliveryCharge = $deliveryCharge;
     
     if(empty($deliveryCharge)){
       $deliveryCharge =0; 
    }
    
    if(empty($freeDeliveryLimit)){
       $freeDeliveryLimit = 0; 
    }
    
    $freeDeliveryText = "";

    
    
    // FREE DELIVERY Applied
    if(!empty($cartBaseTotal) && $cartBaseTotal>$freeDeliveryLimit){
         $deliveryCharge =0; 
         $freeDeliveryText ="You have unlocked the FREE Delivery";
    }
    else if(!empty($cartBaseTotal) && $cartBaseTotal<$freeDeliveryLimit){ // Lessthan Free Delivery Amount
         $remain = $freeDeliveryLimit - $cartBaseTotal;
         $freeDeliveryText = "Add items worth ₹$remain more & get FREE delivery.";
     
    }
    
            if(!empty($coupon) && strcmp($couponType, "coupon") == 0){
      $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)))";
       
       $totalItemRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)))";
       
       $totalItemQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN (((pp.offer_price-(pp.offer_price* ($coupon->percentage/100)))*uc.quantity)) ELSE (((pp.price - (pp.price* ($coupon->percentage/100)) )*uc.quantity)) END)))";
       
        $totalRoundQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END))) - ($totalRoundQuery * ($coupon->percentage/100))";
  
     $builder->select("'$freeDeliveryLimit' as freeDeliveryLimit, '$actualDeliveryCharge' as actualDeliveryCharge, 'COUPON' as cType,'$refId' as refById,'YES' as cApplied,'$freeDeliveryText' as freeDeliveryMsg,$deliveryCharge as deliveryCharge,(CASE WHEN ROUND(($totalItemRoundQuery * ($coupon->percentage/100))) >= $coupon->max_limit  $coupon->max_limit else ROUND(($totalItemRoundQuery * ($coupon->percentage/100))) END) as cAmount,$coupon->percentage as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->percentage/100)))*pp.s_gst/100))) ELSE ((uc.quantity*((pp.price-(pp.price* ($coupon->percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.price-(pp.price* ($coupon->percentage/100)))*pp.s_gst/100))) END)) as taxTotal, ROUND($totalRoundQueryWithCoupon+$deliveryCharge) as totalRoundoff,ROUND($totalItemQueryWithCoupon) as totalWithCoupon"); 
    
   
    }else if(!empty($coupon) && strcmp($couponType, "promo") == 0){
       $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)))";
       
       $totalItemRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)))";
       
       $totalItemQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN (((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*uc.quantity)) ELSE (((pp.price - (pp.price* ($coupon->offer_percentage/100)) )*uc.quantity)) END)))";
       
        $totalRoundQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END))) - ($totalRoundQuery * ($coupon->offer_percentage/100))";
        
     $builder->select("'$freeDeliveryLimit' as freeDeliveryLimit,'$actualDeliveryCharge' as actualDeliveryCharge,'PROMO' as cType,0 as refById,'YES' as cApplied,'$freeDeliveryText' as freeDeliveryMsg,$deliveryCharge as deliveryCharge,(CASE WHEN ROUND(($totalItemRoundQuery * ($coupon->offer_percentage/100))) >= $coupon->max_limit  THEN $coupon->max_limit else ROUND(($totalItemRoundQuery * ($coupon->offer_percentage/100))) END) as cAmount,$coupon->offer_percentage as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*pp.s_gst/100))) ELSE ((uc.quantity*((pp.price-(pp.price* ($coupon->offer_percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.price-(pp.price* ($coupon->offer_percentage/100)))*pp.s_gst/100))) END)) as taxTotal, ROUND($totalRoundQueryWithCoupon+$deliveryCharge) as totalRoundoff,ROUND($totalItemQueryWithCoupon) as totalWithCoupon,ROUND(SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*(pp.gsp_percentage/100)))) ELSE ((uc.quantity*(pp.price*(pp.gsp_percentage/100)))) END))) as appShare"); 
    
   
    } else{
     $builder->select("'$freeDeliveryLimit' as freeDeliveryLimit,'$actualDeliveryCharge' as actualDeliveryCharge,'$freeDeliveryText' as freeDeliveryMsg,'NA' as cType,0 as refById,'NO' as cApplied,0 as cAmount,0 as cPercent,0 as cRPercent,count(uc.id) as totalItems,$deliveryCharge as deliveryCharge,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)) as taxTotal, ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END))+$deliveryCharge) as totalRoundoff,ROUND(SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*(pp.gsp_percentage/100)))) ELSE ((uc.quantity*(pp.price*(pp.gsp_percentage/100)))) END))) as appShare"); 

    }

    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
     
    }
    return $result;
}

// public function getCartTotalWithoutCoupon($userId,$couponId,$couponType){
        
//     $db = \Config\Database::connect();

//     $builder = $db->table('user_cart uc');
        
//     $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');
//     $refId = $this->getRefUser($userId);
//     $coupon;
    
//     if(!empty($couponId) && strcmp($couponType, "coupon") == 0 )
//     $coupon = $this->getCouponById($couponId);
//     else  if(!empty($couponId) && strcmp($couponType, "promo") == 0 )
//     $coupon = $this->getPromoCode($couponId,$userId);
//     $deliveryCharge =  $this->getCartStores($userId);
    
//     if(empty($deliveryCharge)){
//       $deliveryCharge =15; 
//     }
    
    
//     //ROUND(($totalRoundQuery * ($bonus->referral_percentage/100))))
// //ROUND(($totalRoundQuery * ($bonus->referral_percentage/100)))
//  //(CASE WHEN ROUND(($totalRoundQuery * ($bonus->referral_percentage/100))) >= 100  THEN 100 else ROUND(($totalRoundQuery * ($bonus->referral_percentage/100))) END)   
//     // if($this->isFirstOrder($userId) && !empty($refId)  &&  !$this->isCouponApplied($userId)){
//     //   $bonus = $this->getRefBonus();
//     //   $totalRoundQuery ="(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)))";
//     //   $builder->select("'FIRST' as cType, '$refId' as refById,'YES' as cApplied,$deliveryCharge as deliveryCharge,(CASE WHEN ROUND(($totalRoundQuery * ($bonus->referral_percentage/100))) >= $bonus->max_limit  THEN 100 else (($totalRoundQuery * ($bonus->referral_percentage/100))) END) as cAmount,$bonus->referral_percentage as cPercent,$bonus->referral_percentage as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))) END)) as taxTotal,ROUND(($totalRoundQuery - (CASE WHEN (($totalRoundQuery * ($bonus->referral_percentage/100))) >= $bonus->max_limit  THEN 100 else (($totalRoundQuery * ($bonus->referral_percentage/100))) END))+$deliveryCharge)  as totalRoundoff"); 

//     // }else
    
//     if(!empty($coupon) && strcmp($couponType, "coupon") == 0){
//       $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)))";
//      $builder->select("'COUPON' as cType,'$refId' as refById,'YES' as cApplied,$deliveryCharge as deliveryCharge,(CASE WHEN ROUND(($totalRoundQuery * ($coupon->percentage/100))) >= $coupon->max_limit  THEN 100 else ROUND(($totalRoundQuery * ($coupon->percentage/100))) END) as cAmount,$coupon->percentage as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))) END)) as taxTotal,ROUND(($totalRoundQuery - (CASE WHEN (($totalRoundQuery * ($coupon->percentage/100))) >= $coupon->max_limit  THEN 100 else (($totalRoundQuery * ($coupon->percentage/100))) END))+$deliveryCharge)  as totalRoundoff"); 
//      //ROUND($totalRoundQuery - ROUND(($totalRoundQuery * ($coupon->percentage/100)))) as totalRoundoff"
   
//     }else if(!empty($coupon) && strcmp($couponType, "promo") == 0){
//       $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)))";
//      $builder->select("'PROMO' as cType,0 as refById,'YES' as cApplied,$deliveryCharge as deliveryCharge,(CASE WHEN ROUND(($totalRoundQuery * ($coupon->offer_percentage/100))) >= $coupon->max_limit  THEN 100 else ROUND(($totalRoundQuery * ($coupon->offer_percentage/100))) END) as cAmount,$coupon->offer_percentage as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))) END)) as taxTotal,ROUND(($totalRoundQuery - (CASE WHEN (($totalRoundQuery * ($coupon->offer_percentage/100))) >= $coupon->max_limit  THEN 100 else (($totalRoundQuery * ($coupon->offer_percentage/100))) END))+$deliveryCharge)  as totalRoundoff"); 
//      //ROUND($totalRoundQuery - ROUND(($totalRoundQuery * ($coupon->offer_percentage/100)))) as totalRoundoff
   
//     } else{
//      $builder->select("'NA' as cType,0 as refById,'NO' as cApplied,0 as cAmount,0 as cPercent,0 as cRPercent,count(uc.id) as totalItems,$deliveryCharge as deliveryCharge,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))) END)) as taxTotal, ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END))+$deliveryCharge) as totalRoundoff"); 

//     }

    
//     if(!empty($userId)){
//         $builder->where('uc.user_id',$userId);  
//     }
    
   
//     $query = $builder->get();
//     $result = array();
//     $data = array();
//     if($builder->countAll() > 0)
//     {
//       $result = $query->getRow();
     
//     }
//     return $result;
// }

public function isFirstOrder($userId){
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_order uc');
    
    $result=0; 
    if(!empty($userId))
    {
      $result = $builder->where('uc.user_id',$userId)->countAllResults();
     
      if(empty($result) || $result=0 ){
          return true;
      }
      
     
    }
    
    return false;
}

public function getRefUser($userId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user u');
    
    $builder->where("(u.id = '$userId')");

    $builder->select('u.refer_by');  
    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
     $result = $query->getRow();
     
     return $result->refer_by;
     
    }else{
        return ""; 
    }
    
}

public function isCouponApplied($userId){
     
    
    $db = \Config\Database::connect();

    $builder = $db->table('new_user_coupon_usage uc');
    
    $result=0; 
    if(!empty($userId))
    {
      $result = $builder->where('uc.phone',$this->getOrderUserPhone($userId))->countAllResults();
     
      if(!empty($result)){
          return true;
      }
      
     
    }
    
    return false;
}

public function getOrderUserPhone($userId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user u');
    
    $builder->where("(u.id = '$userId')");

    $builder->select('u.phone');  
    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
     $result = $query->getRow();
     
     return $result->phone;
     
    }else{
        return ""; 
    }
    
}

public function getRefBonus(){
    
    $db = \Config\Database::connect();

    $builder = $db->table('coupons_util u');
    
    $builder->select('u.referral_percentage,u.referred_percentage,u.max_limit');  

    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
     $result = $query->getRow();
     return $result;
     
    }else{
        return null; 
    }
    
}



  
}
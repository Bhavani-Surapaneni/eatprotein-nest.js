<?php namespace App\Models;

use CodeIgniter\Model;


class OrderModel extends Model{
    
  protected $table = 'user_order';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['user_id', 'total_items', 'cart_total', 'items_cost', 'offer_price', 'item_total', 'total_tax', 'total_roundoff', 'address_id', 'payment_type', 'order_status','coupon_applied','coupon_percentage','coupon_amount','coupon_type','coupon_code','delivery_charge','app_amount'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
  public function userInprogressOrderCount($userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_order uc');
    
    $result=""; 
   
    if(!empty($userId))
    {
      $result = $builder->where('uc.user_id',$userId)->whereIn('uc.order_status',['1','2','3','0'])->countAllResults();
      if(!empty($result)){
          $result = $result;
      }
    }
    
    return $result;
}

  
  public function getList($limit,$offset,$userId,$status,$fromDate,$toDate,$area,$storeId,$frId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_order uc');
        
    $builder->join('order_address oa', 'oa.order_id = uc.id', 'left');
    $builder->join('store_order so', 'so.order_id = uc.id', 'left'); 
    $builder->join('store s', 's.id = so.store_id', 'left'); 
    $builder->join('user u', 'u.id = uc.user_id', 'left'); 
    
    if(!empty($userId)){
        $builder->join('order_rating orate', "orate.order_id = uc.id AND orate.user_id='$userId'", 'left'); 
    }else{
        $builder->join('order_rating orate', "orate.order_id = uc.id", 'left'); 
    }
    

    $builder->select('uc.*, oa.address,s.name as storeName,u.name as customerName,s.location_name as deliveryLocation,s.city as deliveryCity,s.id as storeId,orate.id as ratingId,orate.store_rating,orate.db_rating'); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
     if(!empty($frId)){
        $builder->where('s.franchise_id',$frId);  
    }
    
    
    if(!empty($area)){
        $builder->where('s.location_name',$area);  
    }
    
    if(!empty($storeId)){
        $builder->where('s.id',$storeId);  
    }
    
    
    if(!empty($status) || strcmp($status, "0") == 0){
        $builder->where('uc.order_status',$status);  
    }
    
    if(!empty($fromDate) && !empty($toDate)){
        // $builder->where('uc.dated',$toDate);  
         $builder->where("DATE_FORMAT(uc.dated,'%Y-%m-%d') >='$fromDate'");
         $builder->where("DATE_FORMAT(uc.dated,'%Y-%m-%d') <='$toDate'");
    }else if(!empty($fromDate)){
        $builder->where('uc.dated',$fromDate);  
    }
    
    if(!empty($limit) && !empty($offset || $offset==0))
    $builder->limit($limit,$offset);
    
    $builder->orderBy('uc.created_at', 'DESC');
    $builder->groupBy('uc.id');
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    return $result;
}


public function getStoreOrderList($limit,$offset,$storeId,$status){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store_order so');
    
    $builder->join('user_order uc', 'so.order_id = uc.id', 'left');    
//    $builder->join('order_address oa', 'oa.order_id = uc.id', 'left');

    $builder->select('uc.*'); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
    if(!empty($status) || strcmp($status, "0") == 0){
        $builder->where('uc.order_status',$status);  
    }
    
    if(!empty($limit) && !empty($offset || $offset==0))
    $builder->limit($limit,$offset);
    
    $builder->orderBy('uc.created_at', 'DESC');
    $builder->groupBy('uc.id');
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    return $result;
}




// -BK, need to validate $range and count of result. - SOLVED.
public function getOrdersCount($storeId,$range,$startDate,$endDate,$status=0){
    
    $db = \Config\Database::connect();

    $builder = $db->table('store_order so');
    
   // $sql ="COUNT(so.id) as ordersCount";
    
   
    
     if(strcmp($range, 'today') == 0){
         $builder->where('date(so.dated)= CURDATE()'); 
    }else if(strcmp($range, 'yesterday') == 0){
         $builder->where('date(so.dated)= CURDATE()-1'); 
    }else if(strcmp($range, 'lastweek') == 0){
         $builder->where('YEARWEEK(so.dated)=YEARWEEK(NOW())-1'); 
    }else if(strcmp($range, 'lastmonth') == 0){
         $builder->where('MONTH(so.dated)=MONTH(curdate())-1'); 
    }else if(strcmp($range, 'threemonth') == 0){
         $builder->where('MONTH(so.dated)=MONTH(curdate())-3'); 
    }else if(strcmp($range, 'sixmonth') == 0){
         $builder->where('MONTH(so.dated)=MONTH(curdate())-6'); 
    }else if(strcmp($range, 'year') == 0){
         $builder->where('MONTH(so.dated)=MONTH(curdate())-12'); 
    }else if(strcmp($range, 'custom') == 0){
        
         if(!empty($startDate) && !empty($endDate)){
           $builder->where("DATE_FORMAT(so.dated,'%Y-%m-%d') >='$startDate'");
           $builder->where("DATE_FORMAT(so.dated,'%Y-%m-%d') <='$endDate'");
      }
    }

    
      $builder->where("so.status",$status);
    
      
      if(!empty($storeId)){
            $builder->where("so.store_id",$storeId); 
      }
      
    $result="0"; 
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}

public function getOrderInfo($orderId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_order uc');
    $builder->join('user u', 'u.id = uc.user_id', 'left'); 
    
    $builder->select('u.name as customerName,u.phone,uc.*'); 
    
    if(!empty($orderId)){
        $builder->where('uc.id',$orderId);  
    }
    
/*  if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);*/
    
    $builder->orderBy('uc.created_at', 'DESC');
    $builder->groupBy('uc.id');
   
    $query = $builder->get();
   
    $result = array();
    $data = array();
    
    $oAddress = $this->getOrderAddress($orderId);
    $oStores = $this->getStores($orderId);
    $oPayment = $this->getOrderPayment($orderId);
   
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
      
      $data= array("info"=>$result,"address"=>$oAddress,"storeItems"=>$oStores,"payment"=>$oPayment);
    }
    return $data;
}

public function getStoresOrderItems($orderId,$storeId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('store_order uc');
     $builder->join('store oa', 'oa.id = uc.store_id', 'left');
     $builder->join('user_order o', 'o.id = uc.order_id', 'left');
     $builder->join('user u', 'u.id = o.user_id', 'left');
     $builder->join('user dboy', 'dboy.id = uc.assigned_boy_id', 'left');
     
    $builder->where('uc.order_id',$orderId);   
    $builder->where('uc.store_id',$storeId);  
    //$builder->groupBy('uc.store_id');
    
    //$builder->select("uc.*");
    $builder->select("oa.name,oa.latitude,oa.longitude,oa.location_name as city,uc.*,u.id as userId,u.name as customerName,u.phone,o.payment_type,dboy.name as dbName,dboy.phone as dbPhone,dboy.db_latitude,dboy.db_longitude");
    
    $query = $builder->get();
    
    // $oAddress = $this->getOrderAddress($orderId);
    
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      
      
      if(!empty($result)){
          
          foreach($result as $store){
             $oItems = $this->getStoreOrders($store->store_id,$orderId);
             $oLogs = $this->getOrderLog($store->store_id,$orderId);
             $data[] = array("store"=>$store,"items"=>$oItems,"logs"=>$oLogs); //"address"=>$oAddress,
          }
          
          if(!empty($data)){
             return $data[0];
          }
      }
    }
    return $data;
}

public function getOrderAddress($orderId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('order_address uc');
    $builder->where('uc.order_id',$orderId);  
    
    $query = $builder->get();
    
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
    }
    return $result;
}


public function getOrderPayment($orderId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('order_payment uc');
    $builder->where('uc.order_id',$orderId);  
    
    $query = $builder->get();
    
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    return $result;
}

public function getStores($orderId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('store_order uc');
    $builder->join('store oa', 'oa.id = uc.store_id', 'left');
    $builder->join('user u', 'u.id = uc.assigned_boy_id', 'left');
     
    $builder->where('uc.order_id',$orderId);  
   // $builder->groupBy('uc.store_id');
    
    $builder->select("oa.name,oa.name,oa.latitude,oa.longitude,oa.location_name as city,u.name as dbName,u.phone as dbPhone,u.db_latitude,u.db_longitude,u.image_path,uc.*");
    
    $query = $builder->get();
    
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      
      
      if(!empty($result)){
          
          foreach($result as $store){
             $oItems = $this->getStoreOrders($store->store_id,$orderId);
             $oLogs = $this->getOrderLog($store->store_id,$orderId);
             $data[] = array("store"=>$store,"items"=>$oItems,"logs"=>$oLogs); 
          }
      }
    }
    return $data;
}

public function getOrderLog($storeId,$orderId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('order_log uc');
        

    $builder->select('uc.*'); 
    
    if(!empty($orderId)){
        $builder->where('uc.order_id',$orderId);  
    }
    
    if(!empty($storeId)){
        $builder->where('uc.store_id',$storeId);  
    }
    

   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    return $result;
}

public function getStoreOrders($storeId,$orderId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('order_item uc');
    $builder->where('uc.order_id',$orderId);
    $builder->where('uc.store_id',$storeId);
    
    $query = $builder->get();
    
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      
    }
    return $result;
}


public function getStoreOrderAppShare($storeId,$orderId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('order_item uc');
    $builder->where('uc.order_id',$orderId);
    $builder->where('uc.store_id',$storeId);
    
    $builder->select('SUM(app_share) as appShareTotal'); 
    
    $query = $builder->get();
    
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
      
    }
    return $result;
}

public function getCount($userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_order uc');
    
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




public function getCartTotal($userId,$storeId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_cart uc');
        
    $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');

    $builder->select('count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((pp.price*uc.quantity)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)) as taxTotal,ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as totalRoundoff'); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
    if(!empty($storeId)){
        $builder->where('uc.store_id',$storeId);  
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

    $builder = $db->table('user_cart uc');
        
 
    $builder->select('uc.store_id'); 
    $builder->distinct();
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
    return $result;
}

public function getOrderStores($orderId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store_order uc');
        
 
    $builder->select('uc.store_id,uc.id,uc.assigned_boy_id'); 
    $builder->distinct();
    if(!empty($orderId)){
        $builder->where('uc.order_id',$orderId);  
    }
    
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    return $result;
}

public function getCartList($userId){
      
     
    $db = \Config\Database::connect();

    // $builder = $db->table('user_cart uc');
        
    // $builder->join('product_nutrition p', 'p.id = uc.product_id', 'left');
    // $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');
    // $builder->join('store s', 's.id = pp.store_id', 'left');

    // $builder->select('pp.product_id as prodId,pp.id as priceId,uc.id as cartId,uc.store_id,p.id as productId,uc.price_id,uc.quantity as cartQuantity,(CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END) as itemTotal,p.product_name as name,p.description,p.image_path,pp.quantity as productQuantity,pp.price,pp.offer,pp.offer_price,pp.c_gst,pp.s_gst,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)) as taxTotal,(CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*(pp.gsp_percentage/100)))) ELSE ((uc.quantity*(pp.price*(pp.gsp_percentage/100)))) END) as appShare,0 as fShare'); 
    
    // if(!empty($userId)){
    //     $builder->where('uc.user_id',$userId);  
    // }
    
    
     $builder = $db->table('user_cart uc');
        
    $builder->join('product_nutrition p', 'p.id = uc.product_id', 'left');
    $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');
    $builder->join('store s', 's.id = uc.store_id', 'left');

    $builder->select("pp.product_id as prodId,pp.id as priceId,uc.id as cartId,uc.store_id,p.id as productId,uc.price_id,uc.quantity as cartQuantity,(CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END) as itemTotal,(CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END) as itemCost, (pp.price*uc.quantity) as itemQtyPrice,
p.product_name as name,p.description,p.image_path,pp.quantity as productQuantity,pp.price,pp.offer,pp.offer_price,pp.c_gst,pp.s_gst,(CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END) as taxTotal,pp.measure,pp.qty,pp.max_quantity,pp.max_measure,p.subcategory_id,p.category_id,(CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*(pp.gsp_percentage/100)))) ELSE ((uc.quantity*(pp.price*(pp.gsp_percentage/100)))) END) as appShare,0 as fShare"); 
    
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


public function getPromoCode($code,$userId){
      
    
    $db = \Config\Database::connect();

     $builder = $db->table('promocode uc');
    
      $builder->join('user_promocode up', 'up.promo_id = uc.id', 'left');
     // $builder->where("(CASE WHEN uc.unique_user='YES' THEN NOT EXISTS(SELECT * from user_promocode WHERE promo_id=uc.id and user_id= $userId ) END)");
    $builder->where("(CASE WHEN uc.unique_user='YES' THEN NOT EXISTS(SELECT * from user_promocode WHERE (promo_id=uc.id and user_id=$userId)) ELSE uc.unique_user='NO' END)"); //OR (user_phone=$phone AND promo_id=uc.id)
    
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
public function getCartTotalUser($userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_cart uc');
        
    $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');
   $refId = $this->getRefUser($userId);
     $coupon =  $this->getCoupon($userId);
    // if($this->isFirstOrder($userId) && !empty($refId) &&  !$this->isCouponApplied($userId)){
    //   $bonus = $this->getRefBonus();
    //   $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)))";
    //  $builder->select("0 as cId,'FIRST'as cType, '$refId' as refById,'YES' as cApplied,ROUND(($totalRoundQuery * ($bonus->referral_percentage/100))) as cAmount,$bonus->referral_percentage as cPercent,$bonus->referral_percentage as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))) END)) as taxTotal,ROUND($totalRoundQuery - ROUND(($totalRoundQuery * ($bonus->referral_percentage/100)))) as totalRoundoff"); 

    // }else 
    
    if(!empty($coupon)){
      $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)))";
     $builder->select("$coupon->id as cId,'COUPON'as cType,'$refId' as refById,'YES' as cApplied,ROUND(($totalRoundQuery * ($coupon->percentage/100))) as cAmount,$coupon->percentage as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)) as taxTotal,ROUND($totalRoundQuery - ROUND(($totalRoundQuery * ($coupon->percentage/100)))) as totalRoundoff"); 
   
    }else{
     $builder->select("0 as cId,'NA'as cType,0 as refById,'NO' as cApplied,0 as cAmount,0 as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)) as taxTotal,ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END))) as totalRoundoff"); 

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


public function getStoresDeliveryCharges($userId){
      
     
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
    
//             if(!empty($coupon) && strcmp($couponType, "coupon") == 0){
//       $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)))";
       
//       $totalItemRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)))";
       
//       $totalItemQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN (((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*uc.quantity)) ELSE (((pp.price - (pp.price* ($coupon->offer_percentage/100)) )*uc.quantity)) END)))";
       
//         $totalRoundQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END))) - ($totalRoundQuery * ($coupon->offer_percentage/100))";
  
//      $builder->select("'COUPON' as cType,'$refId' as refById,'YES' as cApplied,$deliveryCharge as deliveryCharge,(CASE WHEN ROUND(($totalItemRoundQuery * ($coupon->offer_percentage/100))) >= $coupon->max_limit  THEN ROUND(($totalItemRoundQuery * ($coupon->offer_percentage/100))) else ROUND(($totalItemRoundQuery * ($coupon->offer_percentage/100))) END) as cAmount,$coupon->offer_percentage as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*pp.s_gst/100))) ELSE ((uc.quantity*((pp.price-(pp.price* ($coupon->offer_percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.price-(pp.price* ($coupon->offer_percentage/100)))*pp.s_gst/100))) END)) as taxTotal, ROUND($totalRoundQueryWithCoupon+$deliveryCharge) as totalRoundoff,ROUND($totalItemQueryWithCoupon) as totalWithCoupon"); 
    
   
//     }else if(!empty($coupon) && strcmp($couponType, "promo") == 0){
//       $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)))";
       
//       $totalItemRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)))";
       
//       $totalItemQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN (((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*uc.quantity)) ELSE (((pp.price - (pp.price* ($coupon->offer_percentage/100)) )*uc.quantity)) END)))";
       
//         $totalRoundQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END))) - ($totalRoundQuery * ($coupon->offer_percentage/100))";
        
//      $builder->select("'PROMO' as cType,0 as refById,'YES' as cApplied,$deliveryCharge as deliveryCharge,(CASE WHEN ROUND(($totalItemRoundQuery * ($coupon->offer_percentage/100))) >= $coupon->max_limit  THEN ROUND(($totalItemRoundQuery * ($coupon->offer_percentage/100))) else ROUND(($totalItemRoundQuery * ($coupon->offer_percentage/100))) END) as cAmount,$coupon->offer_percentage as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*pp.s_gst/100))) ELSE ((uc.quantity*((pp.price-(pp.price* ($coupon->offer_percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.price-(pp.price* ($coupon->offer_percentage/100)))*pp.s_gst/100))) END)) as taxTotal, ROUND($totalRoundQueryWithCoupon+$deliveryCharge) as totalRoundoff,ROUND($totalItemQueryWithCoupon) as totalWithCoupon"); 
    
   
//     } else{
//      $builder->select("'NA' as cType,0 as refById,'NO' as cApplied,0 as cAmount,0 as cPercent,0 as cRPercent,count(uc.id) as totalItems,$deliveryCharge as deliveryCharge,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)) as taxTotal, ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END))+$deliveryCharge) as totalRoundoff"); 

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
public function getCartTotalWithoutCoupon($userId,$couponId,$couponType){
        
    $db = \Config\Database::connect();

    $builder = $db->table('user_cart uc');
        
    $builder->join('product_price pp', 'pp.id = uc.price_id', 'left');
    $refId = $this->getRefUser($userId);
    $coupon;
    
    if(!empty($couponId) && strcmp($couponType, "coupon") == 0 )
    $coupon = $this->getCouponById($couponId);
    else  if(!empty($couponId) && strcmp($couponType, "promo") == 0 )
    $coupon = $this->getPromoCode($couponId,$userId);
    $deliveryCharge = $this->getStoresDeliveryCharges($userId);
    if(empty($deliveryCharge)){
      $deliveryCharge =15; 
    }
    
    if(!empty($coupon) && strcmp($couponType, "coupon") == 0){
    //   $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)))";
    //  $builder->select("'COUPON' as cType,'$refId' as refById,'YES' as cApplied,$deliveryCharge as deliveryCharge,(CASE WHEN ROUND(($totalRoundQuery * ($coupon->percentage/100))) >= $coupon->max_limit  THEN 100 else ROUND(($totalRoundQuery * ($coupon->percentage/100))) END) as cAmount,$coupon->percentage as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))) END)) as taxTotal,ROUND(($totalRoundQuery - (CASE WHEN (($totalRoundQuery * ($coupon->percentage/100))) >= $coupon->max_limit  THEN 100 else (($totalRoundQuery * ($coupon->percentage/100))) END))+$deliveryCharge)  as totalRoundoff"); 
    
         $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)))";
       
       $totalItemRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)))";
       
       $totalItemQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN (((pp.offer_price-(pp.offer_price* ($coupon->percentage/100)))*uc.quantity)) ELSE (((pp.price - (pp.price* ($coupon->percentage/100)) )*uc.quantity)) END)))";
       
        $totalRoundQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END))) - ($totalRoundQuery * ($coupon->percentage/100))";
  
     $builder->select("'COUPON' as cType,'$refId' as refById,'YES' as cApplied,$deliveryCharge as deliveryCharge,(CASE WHEN ROUND(($totalItemRoundQuery * ($coupon->percentage/100))) >= $coupon->max_limit  THEN ROUND(($totalItemRoundQuery * ($coupon->percentage/100))) else ROUND(($totalItemRoundQuery * ($coupon->percentage/100))) END) as cAmount,$coupon->percentage as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->percentage/100)))*pp.s_gst/100))) ELSE ((uc.quantity*((pp.price-(pp.price* ($coupon->percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.price-(pp.price* ($coupon->percentage/100)))*pp.s_gst/100))) END)) as taxTotal, ROUND($totalRoundQueryWithCoupon+$deliveryCharge) as totalRoundoff,ROUND($totalItemQueryWithCoupon) as totalWithCoupon"); 
      
    
    }else if(!empty($coupon) && strcmp($couponType, "promo") == 0){
            $totalRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)))";
       
      $totalItemRoundQuery ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)))";
       
      $totalItemQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN (((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*uc.quantity)) ELSE (((pp.price - (pp.price* ($coupon->offer_percentage/100)) )*uc.quantity)) END)))";
       
        $totalRoundQueryWithCoupon  ="ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END))) - ($totalRoundQuery * ($coupon->offer_percentage/100))";
        
    $sql = "'PROMO' as cType,0 as refById,'YES' as cApplied,$deliveryCharge as deliveryCharge,(CASE WHEN ROUND(($totalItemRoundQuery * ($coupon->offer_percentage/100))) >= $coupon->max_limit  THEN ROUND(($totalItemRoundQuery * ($coupon->offer_percentage/100))) else ROUND(($totalItemRoundQuery * ($coupon->offer_percentage/100))) END) as cAmount,$coupon->offer_percentage as cPercent,0 as cRPercent,count(uc.id) as totalItems,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.offer_price-(pp.offer_price* ($coupon->offer_percentage/100)))*pp.s_gst/100))) ELSE ((uc.quantity*((pp.price-(pp.price* ($coupon->offer_percentage/100)))*pp.c_gst/100))+(uc.quantity*((pp.price-(pp.price* ($coupon->offer_percentage/100)))*pp.s_gst/100))) END)) as taxTotal, ROUND($totalRoundQueryWithCoupon+$deliveryCharge) as totalRoundoff,ROUND($totalItemQueryWithCoupon) as totalWithCoupon";
    
   //echo $sql;
        
     $builder->select($sql); 
   
    } else{
        
          $builder->select("'NA' as cType,0 as refById,'NO' as cApplied,0 as cAmount,0 as cPercent,0 as cRPercent,count(uc.id) as totalItems,$deliveryCharge as deliveryCharge,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END)) as taxTotal, ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))+(uc.quantity*(pp.offer_price*pp.s_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))+(uc.quantity*(pp.price*pp.s_gst/100))) END))+$deliveryCharge) as totalRoundoff"); 
    //  $builder->select("'NA' as cType,0 as refById,'NO' as cApplied,0 as cAmount,0 as cPercent,0 as cRPercent,count(uc.id) as totalItems,$deliveryCharge as deliveryCharge,SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END)) as cartTotal, SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END)) as itemTotal,SUM(pp.price*uc.quantity) as itemsCost,(SUM(pp.price*uc.quantity) - SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)) ELSE ((pp.price*uc.quantity)) END))) as offerPrice,SUM((CASE WHEN pp.offer>0 THEN ((uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((uc.quantity*(pp.price*pp.c_gst/100))) END)) as taxTotal, ROUND(SUM((CASE WHEN pp.offer>0 THEN ((pp.offer_price*uc.quantity)+(uc.quantity*(pp.offer_price*pp.c_gst/100))) ELSE ((pp.price*uc.quantity)+(uc.quantity*(pp.price*pp.c_gst/100))) END))+$deliveryCharge) as totalRoundoff"); 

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


public function getUserTokens($userId,$storeId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user u');
    
    if(!empty($userId))
    $builder->where("(u.id = '$userId')");
    
    
     if(!empty($storeId))
    $builder->where("(u.organization_id = '$storeId')");

    $builder->select('u.phone,u.id,u.organization_id,u.notification_token,u.os_type');  
    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
     $result = $query->getRow();
     
     return $result;
     
    }else{
        return ""; 
    }
    
}


public function getAdminTokens(){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user u');
    
    
    $builder->where("(u.role_id = '1')");

    $builder->select('u.phone,u.id,u.organization_id,u.notification_token,u.os_type');  
    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
     $result = $query->getRow();
     
     return $result;
     
    }else{
        return ""; 
    }
    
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

public function getRefBonus(){
    
    $db = \Config\Database::connect();

    $builder = $db->table('coupons_util u');
    
    $builder->select('u.referral_percentage,u.referred_percentage,u.max_limit,u.expire_days');  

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
<?php namespace App\Models;

use CodeIgniter\Model;


class DashboardModel extends Model{
    
    
    
//   public function getList($limit,$offset,$userId,$status,$fromDate,$toDate){
      
     
//     $db = \Config\Database::connect();

//     $builder = $db->table('user_order uc');
        
//     $builder->join('order_address oa', 'oa.order_id = uc.id', 'left');
//     $builder->join('store_order so', 'so.order_id = uc.id', 'left'); 
//     $builder->join('store s', 's.id = so.store_id', 'left'); 
//     $builder->join('user u', 'u.id = uc.user_id', 'left'); 
    
//     if(!empty($userId)){
//         $builder->join('order_rating orate', "orate.order_id = uc.id AND orate.user_id='$userId'", 'left'); 
//     }else{
//         $builder->join('order_rating orate', "orate.order_id = uc.id", 'left'); 
//     }
    

//     $builder->select('uc.*, oa.address,s.name as storeName,u.name as customerName,s.location_name as deliveryLocation,s.city as deliveryCity,s.id as storeId,orate.id as ratingId,orate.store_rating,orate.db_rating'); 
    
//     if(!empty($userId)){
//         $builder->where('uc.user_id',$userId);  
//     }
    
//     if(!empty($status) || strcmp($status, "0") == 0){
//         $builder->where('uc.order_status',$status);  
//     }
    
//     if(!empty($fromDate) && !empty($toDate)){
//         // $builder->where('uc.dated',$toDate);  
//          $builder->where("DATE_FORMAT(uc.dated,'%Y-%m-%d') >='$fromDate'");
//          $builder->where("DATE_FORMAT(uc.dated,'%Y-%m-%d') <='$toDate'");
//     }else if(!empty($fromDate)){
//         $builder->where('uc.dated',$fromDate);  
//     }
    
//     if(!empty($limit) && !empty($offset || $offset==0))
//     $builder->limit($limit,$offset);
    
//     $builder->orderBy('uc.created_at', 'DESC');
//     $builder->groupBy('uc.id');
   
//     $query = $builder->get();
//     $result = array();
//     $data = array();
//     if($builder->countAll() > 0)
//     {
//       $result = $query->getResult();
//     }
//     return $result;
// }    

  public function getFoStoreList($foId,$month='',$year=''){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('payment_fo fo');
    $builder->join('store s', 's.id = fo.store_id', 'left'); 
    
    $builder->select('ROUND(SUM(ROUND((fo.total_app_share - fo.platform_fee - fo.package_charge - fo.coupon_cost - fo.actual_db_charge)))) as totalAmount,ROUND(SUM(fo.fo_payment)) as foPayment,s.id as storeId,s.name as storeName,COUNT(fo.order_id) as ordersCount'); 
    
    if(!empty($foId)){
        $builder->where('fo.fo_id',$foId);  
    }
    if(!empty($month) && !empty($year)){
         $builder->where('MONTHNAME(fo.updated_at)',$month);
         $builder->where('YEAR(fo.updated_at)',$year);
    }
      $builder->where("fo.status","ORDER_PROCESSED");
    
    if(!empty($limit) && !empty($offset || $offset==0))
    $builder->limit($limit,$offset);
    
    $builder->orderBy('fo.created_at', 'DESC');
    $builder->groupBy('fo.store_id');
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    return $result;
}
    

public function getFoAmount($foId){
     $db = \Config\Database::connect();

    $builder = $db->table('payment_fo fo');
  
    $builder->select("ROUND(SUM(fo.fo_payment)) as foPayment"); 
    
    if(!empty($foId)){
        $builder->where('fo.fo_id',$foId);  
    }
     $builder->where('fo.status','ORDER_PROCESSED');  
    
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
    }
    return $result->foPayment;
    
}    

public function getOrdersAmount(){
     $db = \Config\Database::connect();

    $builder = $db->table('payment_fo fo');
  
    $builder->select("ROUND(SUM(fo.order_amount)) as total_order_amount"); 
    
   
     $builder->where('fo.status','ORDER_PROCESSED');  
    
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
    }
    return $result->total_order_amount;
    
}  

public function getAppAmount(){
     $db = \Config\Database::connect();

    $builder = $db->table('payment_fo fo');
  
    $builder->select("ROUND(SUM(fo.app_payment)) as total_appPayment"); 
    
   
     $builder->where('fo.status','ORDER_PROCESSED');  
    
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
    }
    return $result->total_appPayment;
    
}   
    

public function getOrdersCount($foId){
      
     
    $db = \Config\Database::connect();
    
    
    $builder = $db->table('user_order uo');
    
    if(!empty($foId)){
        $builder->join('store_order so', 'so.order_id = uo.id', 'left'); 
        $builder->join('store s', 's.id = so.store_id', 'left');
         if(!empty($foId)){
        $builder->where('s.franchise_id',$foId);  
        }
    }

    
    
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}


public function getEmployeesCount($foId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user uo');
    
    if(!empty($foId)){
        $builder->where("uo.super_user_id",$foId);
    }
    $builder->whereIn("uo.role_id",array("3","6","7","10"));
    
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}

public function getCustomerCount(){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user uo');
    $builder->where("uo.role_id","5");
    
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}


public function getLocationsCount($foId){
      
     
   $db = \Config\Database::connect();

    $builder = $db->table('store cc');
    if(!empty($foId)){
        $builder->where("cc.franchise_id",$foId);
    }
    $builder->distinct();
    $builder->groupBy('cc.location_name');
    
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}


public function getStoresCount($foId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store uo');
     if(!empty($foId)){
        $builder->where("uo.franchise_id",$foId);
    }
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}


public function getProductsCount(){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('product_nutrition uo');
    
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}


public function getDeliveryBoyTotalAmount($dbId,$weekStart='',$weekEnd=''){
     $db = \Config\Database::connect();

    $builder = $db->table('payment_fo fo');
  
    $builder->select("ROUND(SUM(fo.actual_db_charge)) as db_total_payment"); 
    
    if(!empty($dbId)){
        $builder->where('fo.db_id',$dbId);  
    }
     if(!empty($weekStart)){
       $builder->where("fo.updated_at BETWEEN '".$weekStart."' AND '".$weekEnd."'");
    }
    
    
     $builder->where('fo.status','ORDER_PROCESSED');  
    
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
    }
    return $result->db_total_payment;
    
}    

  
}
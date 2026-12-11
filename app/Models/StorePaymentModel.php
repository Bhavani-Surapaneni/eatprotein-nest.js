<?php namespace App\Models;

use CodeIgniter\Model;


class StorePaymentModel extends Model{
    
  protected $table = 'payment_store';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['dated', 'store_id', 'orders_count', 'orders_amount', 'fo_payment', 'app_payment', 'store_payment','delivery_charges','payment_status','comments','transaction_id','transaction_date'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  public function storePayments($limit = 500,$offset = 0,$storeId,$startDate,$endDate){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('payment_fo cc');
      $builder->join('user u', 'u.id = cc.fo_id', 'left');
  $builder->join('store s', 's.id = cc.store_id', 'left');
  $builder->join('store_order so', 'so.store_id = cc.store_id AND cc.order_id= so.order_id', 'left');
    //  $builder->select('cc.*,ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge)) as finalPayShare'); 
    
    
     $builder->select("so.tax,so.status,so.store_price,s.name as storeName,cc.order_id,u.name as foName,cc.dated,DATE_FORMAT(cc.dated, '%d %M, %Y') as duration, cc.total_app_share as appPayment,cc.order_amount as orderPayment, cc.store_payment as storePayment, cc.fo_payment as foPayment,cc.delivery_charges as deliveryCharges,cc.coupon_cost as couponCost,cc.package_charge as packageCharge,cc.platform_fee as platformFee,(cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge) as finalPayShare"); 
    
    
   $builder->where("cc.status",'ORDER_PROCESSED');
    
     if(!empty($storeId)){
        $builder->where("cc.store_id",$storeId);
    }
    
    if(!empty($startDate) && !empty($endDate)){
           $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') >='$startDate'");
           $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') <='$endDate'");
    }else if(!empty($startDate)){
          $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') ='$startDate'");
    }else if(!empty($endDate)){
        
          $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') ='$endDate'");
      }
       
    
    // if(!empty($limit) && !empty($offset))
    // $builder->limit($limit,$offset);
    $builder->orderBy('cc.id', "DESC");

    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      
    }
    return $result;
}
  
public function getList($limit = 500,$offset = 0,$storeId,$startDate,$endDate){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('payment_fo cc');
    $builder->join('store s', 's.id = cc.store_id', 'left');
    $builder->join('store_order so', 'so.store_id = cc.store_id AND cc.order_id= so.order_id', 'left');    
     $builder->select("SUM(so.tax) as tax,SUM(so.store_price) as store_price,s.name as storeName,s.id as storeId, COUNT(cc.order_id) as ordersCount, SUM(cc.actual_db_charge) as dbCharges,cc.dated, DATE_FORMAT(cc.dated, '%d %M %Y') as duration, SUM(cc.total_app_share) as appPayment,SUM(cc.order_amount) as orderPayment, SUM(cc.store_payment) as storePayment, SUM(cc.fo_payment) as foPayment,SUM(cc.delivery_charges) as deliveryCharges,SUM(cc.coupon_cost) as couponCost,SUM(cc.package_charge) as packageCharge,SUM(cc.platform_fee) as platformFee,SUM(ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge))) as finalPayShare"); 
    
    
    // if(!empty($foId)){
    //     $builder->where("cc.fo_id",$foId);
    // }
    $builder->where("cc.status",'ORDER_PROCESSED');
    
     if(!empty($storeId)){
        $builder->where("cc.store_id",$storeId);
    }
    
    
    if(!empty($startDate) && !empty($endDate)){
           $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') >='$startDate'");
           $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') <='$endDate'");
      }
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    $builder->orderBy('cc.id', "DESC");
    $builder->groupBy('cc.dated');
    $builder->groupBy('cc.store_id');

    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      
    }
    return $result;
}

//   public function getList($limit = 500,$offset = 0,$storeId){
      
     
//     $db = \Config\Database::connect();

//     $builder = $db->table('payment_fo cc');
//       $builder->join('user u', 'u.id = cc.fo_id', 'left');
//   $builder->join('store s', 's.id = cc.store_id', 'left');

//     //  $builder->select('cc.*,ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge)) as finalPayShare'); 
    
    
//      $builder->select("s.name as storeName,u.name as foName,DATE_FORMAT(dated, '%M %Y') as duration, SUM(cc.total_app_share) as appPayment,SUM(cc.order_amount) as orderPayment, SUM(cc.store_payment) as storePayment, SUM(cc.fo_payment) as foPayment,SUM(cc.delivery_charges) as deliveryCharges,SUM(cc.coupon_cost) as couponCost,SUM(cc.package_charge) as packageCharge,SUM(cc.platform_fee) as platformFee,SUM(ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge))) as finalPayShare"); 
    
    
    
//      if(!empty($storeId)){
//         $builder->where("cc.store_id",$storeId);
//     }
    
    
//     // if(!empty($startDate) && !empty($endDate)){
//     //       $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') >='$startDate'");
//     //       $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') <='$endDate'");
//     //   }
    
//     // if(!empty($limit) && !empty($offset))
//     // $builder->limit($limit,$offset);
//     $builder->orderBy('cc.id', "DESC");

//     $query = $builder->get();
//     $result = array();
//     $data = array();
//     if($builder->countAll() > 0)
//     {
//       $result = $query->getResult();
      
//     }
//     return $result;
// }
  
}

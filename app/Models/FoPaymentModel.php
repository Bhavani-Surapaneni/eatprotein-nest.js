<?php namespace App\Models;

use CodeIgniter\Model;


class FoPaymentModel extends Model{
    
  protected $table = 'payment_fo';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['dated', 'fo_id', 'order_id', 'order_amount', 'fo_payment', 'app_payment', 'store_id', 'store_payment', 'db_id', 'delivery_charges', 'actual_db_charge', 'status', 'coupon_cost', 'package_charge', 'platform_fee', 'final_app_amount', 'comments','total_app_share'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  

  public function getList($limit = 500,$offset = 0,$foId,$storeId,$startDate,$endDate){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('payment_fo cc');
      $builder->join('user u', 'u.id = cc.fo_id', 'left');
      $builder->join('user_order o', 'o.id = cc.order_id', 'left');
      $builder->join('user c', 'c.id = o.user_id', 'left');
      $builder->join('order_address oa', 'oa.order_id = o.user_id', 'left');
      $builder->join('store s', 's.id = cc.store_id', 'left');

 
    //  $builder->select('cc.*,ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge)) as finalPayShare'); 
    
    
    //  $builder->select("c.name as customerName,cc.order_id,oa.landmark as address,o.payment_type as paymentType,s.name as storeName,s.id as storeId,o.order_status as orderStatus, u.name as foName,DATE_FORMAT(cc.dated, '%M %Y') as duration, SUM(cc.total_app_share) as appPayment,SUM(cc.order_amount) as orderPayment, SUM(cc.store_payment) as storePayment, SUM(cc.fo_payment) as foPayment,SUM(cc.delivery_charges) as deliveryCharges,SUM(cc.coupon_cost) as couponCost,SUM(cc.package_charge) as packageCharge,SUM(cc.platform_fee) as platformFee,SUM(ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge))) as finalPayShare"); 
    
    $builder->select("c.name as customerName,cc.order_id,oa.landmark as address,o.payment_type as paymentType,s.name as storeName,s.id as storeId,o.order_status as orderStatus,
 u.name as foName,DATE_FORMAT(cc.dated, '%M %Y') as duration,cc.dated, SUM(cc.total_app_share) as appPayment,SUM(cc.order_amount) as orderPayment, SUM(cc.store_payment) as storePayment, SUM(cc.fo_payment) as foPayment,SUM(cc.delivery_charges) as deliveryCharges,SUM(cc.coupon_cost) as couponCost,SUM(cc.package_charge) as packageCharge,SUM(cc.platform_fee) as platformFee,SUM(ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge))) as finalPayShare"); 
    
    
    if(!empty($foId)){
        $builder->where("cc.fo_id",$foId);
    }
    
     if(!empty($storeId)){
        $builder->where("cc.store_id",$storeId);
    }
    
      $builder->where("cc.status","ORDER_PROCESSED");
      
    if(!empty($startDate) && !empty($endDate)){
           $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') >='$startDate'");
           $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') <='$endDate'");
      }
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    $builder->orderBy('cc.id', "DESC");
    $builder->groupBy('cc.dated');
    $builder->groupBy('cc.fo_id');
    $builder->groupBy('cc.order_id');

    
    $query = $builder->get();
    
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      
    }
    return $result;
}


public function adminFoList($limit = 500,$offset = 0,$foId,$storeId,$startDate,$endDate){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('payment_fo cc');
        $builder->join('user u', 'u.id = cc.fo_id', 'left');
         $builder->join('user_order o', 'o.id = cc.order_id', 'left');
      $builder->join('user c', 'c.id = o.user_id', 'left');
      $builder->join('order_address oa', 'oa.order_id = o.user_id', 'left');
      $builder->join('store s', 's.id = cc.store_id', 'left');
      
        $builder->select("c.name as customerName,cc.order_id,cc.fo_id,oa.landmark as address,o.payment_type as paymentType,s.name as storeName,s.id as storeId,o.order_status as orderStatus,
 u.name as foName,DATE_FORMAT(cc.dated, '%M %Y') as duration,cc.dated, SUM(cc.total_app_share) as appPayment,SUM(cc.order_amount) as orderPayment, SUM(cc.store_payment) as storePayment, SUM(cc.fo_payment) as foPayment,SUM(cc.delivery_charges) as deliveryCharges,SUM(cc.coupon_cost) as couponCost,SUM(cc.package_charge) as packageCharge,SUM(cc.platform_fee) as platformFee,SUM(ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge))) as finalPayShare"); 
   
    //  $builder->select("u.name as foName,DATE_FORMAT(dated, '%M %Y') as duration, SUM(cc.total_app_share) as appPayment,SUM(cc.order_amount) as orderPayment, SUM(cc.store_payment) as storePayment, SUM(cc.fo_payment) as foPayment,SUM(cc.delivery_charges) as deliveryCharges,SUM(cc.coupon_cost) as couponCost,SUM(cc.package_charge) as packageCharge,SUM(cc.platform_fee) as platformFee,SUM(ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge))) as finalPayShare"); 
    
    
    if(!empty($foId)){
        $builder->where("cc.fo_id",$foId);
    }
    
     if(!empty($storeId)){
        $builder->where("cc.store_id",$storeId);
    }
    
     $builder->where("cc.status","ORDER_PROCESSED");
     
    if(!empty($startDate) && !empty($endDate)){
           $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') >='$startDate'");
           $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') <='$endDate'");
      }
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    $builder->orderBy('cc.id', "DESC");
    $builder->groupBy('MONTH(cc.dated)');
    $builder->groupBy('cc.fo_id');

    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      
    }
    return $result;
}

public function adminPaymentList($limit = 500,$offset = 0,$foId,$storeId,$startDate,$endDate){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('payment_fo cc');
    $builder->join('store s', 's.id = cc.store_id', 'left');
        
     $builder->select("s.name as storeName,s.id as storeId, COUNT(cc.order_id) as ordersCount, SUM(cc.actual_db_charge) as dbCharges, DATE_FORMAT(dated, '%d %M %Y') as duration, SUM(cc.total_app_share) as appPayment,SUM(cc.order_amount) as orderPayment, SUM(cc.store_payment) as storePayment, SUM(cc.fo_payment) as foPayment,SUM(cc.delivery_charges) as deliveryCharges,SUM(cc.coupon_cost) as couponCost,SUM(cc.package_charge) as packageCharge,SUM(cc.platform_fee) as platformFee,SUM(ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge))) as finalPayShare"); 
    
    $builder->where('cc.status','ORDER_PROCESSED');
    if(!empty($foId)){
        $builder->where("cc.fo_id",$foId);
    }
    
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
  
}
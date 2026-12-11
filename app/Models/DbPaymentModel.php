<?php namespace App\Models;

use CodeIgniter\Model;


class DbPaymentModel extends Model{
    
  protected $table = 'payment_db';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['dated', 'db_id','store_id', 'orders_count', 'orders_amount', 'fo_payment', 'app_payment', 'store_payment','delivery_charges','payment_status','comments','transaction_id','transaction_date'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
  
  public function getList($limit = 500,$offset = 0,$dbId,$startDate,$endDate){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('payment_fo cc');
     $builder->join('user u', "u.id=cc.db_id", 'left');
     
    $builder->join('store s', 's.id = cc.store_id', 'left');
    $builder->join('store_order so', 'so.store_id = cc.store_id AND cc.order_id= so.order_id', 'left'); 
    
      $builder->select("date_add(cc.dated, interval  -WEEKDAY(cc.dated) day) FirstDayOfWeek, date_add(date_add(cc.dated, interval  -WEEKDAY(cc.dated) day), interval 6 day) LastDayOfWeek,u.name as dbName,SUM(so.tax) as tax,SUM(so.store_price) as store_price,s.name as storeName,s.id as storeId, COUNT(cc.order_id) as ordersCount, SUM(cc.actual_db_charge) as dbCharges,cc.dated, DATE_FORMAT(cc.dated, '%d %M %Y') as duration, SUM(cc.total_app_share) as appPayment,SUM(cc.order_amount) as orderPayment, SUM(cc.store_payment) as storePayment, SUM(cc.fo_payment) as foPayment,SUM(cc.delivery_charges) as deliveryCharges,SUM(cc.coupon_cost) as couponCost,SUM(cc.package_charge) as packageCharge,SUM(cc.platform_fee) as platformFee,SUM(ROUND((cc.total_app_share - cc.platform_fee - cc.package_charge - cc.coupon_cost - cc.actual_db_charge))) as finalPayShare"); 
    
  
    
    
    // if(!empty($foId)){
    //     $builder->where("cc.fo_id",$foId);
    // }
    
     if(!empty($dbId)){
        $builder->where("cc.db_id",$dbId);
    }
    
    $builder->where("cc.status","ORDER_PROCESSED");
    
    
    if(!empty($startDate) && !empty($endDate)){
           $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') >='$startDate'");
           $builder->where("DATE_FORMAT(cc.dated,'%Y-%m-%d') <='$endDate'");
      }
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    $builder->orderBy('LastDayOfWeek', "DESC");
    $builder->groupBy('week(cc.dated)');
   $builder->groupBy('cc.db_id');

    $query = $builder->get();
   //echo  $db->getLastQuery();
   //die;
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

//     $builder = $db->table('payment_db cc');
    
//   $builder->join('user s', "s.id=cc.db_id", 'left');

//     $builder->select('cc.*,s.name as dbName'); 
    
    
//     if(!empty($storeId)){
//         $builder->where("cc.store_id",$storeId);
//     }
    
    
//     if(!empty($limit) && !empty($offset))
//     $builder->limit($limit,$offset);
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
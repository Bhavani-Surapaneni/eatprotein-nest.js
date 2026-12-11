<?php namespace App\Models;

use CodeIgniter\Model;


class OrderStoreModel extends Model{
    
  protected $table = 'store_order';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['order_id', 'tax', 'store_id', 'store_price', 'items_price', 'offer_price', 'total_price', 'accepted_manager_id', 'assigned_boy_id', 'status'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
    public function getList($limit,$offset,$storeId,$assignedId,$status,$startDate,$endDate){
      
    
    $db = \Config\Database::connect();

    $builder = $db->table('store_order uc');
    
    $builder->join('store s','s.id = uc.store_id', 'left');    
    $builder->join('order_address oa', 'oa.order_id = uc.order_id', 'left');
    $builder->join('user_order o', 'o.id = uc.order_id', 'left');
    $builder->join('user u', 'u.id = o.user_id', 'left');
     $builder->join('user dboy', 'dboy.id = uc.assigned_boy_id', 'left');
     

    //$builder->select('u.name as customerName,u.phone,uc.*, oa.address,oa.latitude as orderLat,oa.longitude as orderLng,dboy.name as dbName,dboy.phone as dbPhone,dboy.db_latitude,dboy.db_longitude'); 
    
        $builder->select('oa.landmark,u.name as customerName,s.name as store_name,o.payment_type,u.phone,uc.*, dboy.name as dbName,dboy.phone as dbPhone,dboy.db_latitude,dboy.db_longitude,o.coupon_applied,o.coupon_amount,o.coupon_type,o.coupon_code'); 

    
    if(!empty($storeId)){
        $builder->where('uc.store_id',$storeId);  
    }
    
    
     if(!empty($assignedId)){
        $builder->where('uc.assigned_boy_id',$assignedId);  
    }
    
    
     if(!empty($startDate) && !empty($endDate)){
           $builder->where("DATE_FORMAT(uc.dated,'%Y-%m-%d') >='$startDate'");
           $builder->where("DATE_FORMAT(uc.dated,'%Y-%m-%d') <='$endDate'");
      }
    
    if(!empty($status) || strcmp($status,"0")==0){
        $builder->where('uc.status',$status);  
    }
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    
    $builder->orderBy('uc.created_at', 'DESC');
    $builder->groupBy('uc.id');
   
    $query = $builder->get();
   // echo $db->getLastQuery();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    return $result;
}

  
}
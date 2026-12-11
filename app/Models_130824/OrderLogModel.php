<?php namespace App\Models;

use CodeIgniter\Model;


class OrderLogModel extends Model{
    
  protected $table = 'order_log';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['order_id', 'store_id', 'status', 'status_text', 'updated_by','notes'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getOrderLog($orderId,$storeId){
      
     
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


  
}
<?php namespace App\Models;

use CodeIgniter\Model;


class PaymentModel extends Model{
    
  protected $table = 'payment';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['dated', 'store_id', 'orders_count', 'orders_amount', 'fo_payment', 'app_payment', 'store_payment','delivery_charges','payment_status','comments','transaction_id','transaction_date'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  

  public function getList($limit = 500,$offset = 0,$storeId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('payment cc');
    
   $builder->join('store s', "s.id=cc.store_id", 'left');

    $builder->select('cc.*,s.name as storeName'); 
    
    
    if(!empty($storeId)){
        $builder->where("cc.store_id",$storeId);
    }
    
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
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
  
}
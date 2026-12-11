<?php namespace App\Models;

use CodeIgniter\Model;


class CouponModel extends Model{
    
  protected $table = 'user_coupon';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['user_id', 'refer_id', 'percentage','max_limit','expire_date', 'order_id', 'status','approved_by', 'notes'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($limit,$offset,$userId){
      
     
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
  
}
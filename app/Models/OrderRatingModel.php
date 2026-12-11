<?php namespace App\Models;

use CodeIgniter\Model;


class OrderRatingModel extends Model{
    
  protected $table = 'order_rating';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['order_id','db_id','user_id', 'rating', 'comments','store_rating','db_rating','store_id'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getRating($orderId,$userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('order_rating uc');
        

    $builder->select('uc.*'); 
    
    if(!empty($orderId)){
        $builder->where('uc.order_id',$orderId);  
    }
    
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


  
}
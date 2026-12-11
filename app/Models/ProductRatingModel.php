<?php namespace App\Models;

use CodeIgniter\Model;


class ProductRatingModel extends Model{
    
  protected $table = 'product_rating';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['order_id','store_id','user_id','product_id','price_id','rating','comments'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getRating($orderId,$userId,$productId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('product_rating uc');
        

    $builder->select('uc.*'); 
    
    if(!empty($orderId)){
        $builder->where('uc.order_id',$orderId);  
    }
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
    if(!empty($productId)){
        $builder->where('uc.product_id',$productId);  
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
<?php namespace App\Models;

use CodeIgniter\Model;


class WishlistModel extends Model{
    
  protected $table = 'store_like';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['user_id','store_id'];
  
  protected $useAutoIncrement = true;
  //protected $useSoftDeletes = true;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($limit,$offset,$userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store_like uc');
        
    $builder->select('uc.id'); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
    if(!empty($limit) && (!empty($offset) || $offset=0))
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
<?php namespace App\Models;

use CodeIgniter\Model;


class ProductImageModel extends Model{
    
  protected $table = 'product_image';
  
  protected $primaryKey = 'id';
  protected $allowedFields = [ 'product_id','image_path'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($productId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('product_image p');
    
    $query ="p.*";
    
        if(!empty($productId)){
        $builder->where('p.product_id',$productId);  
    }
  
    $builder->distinct();
  
     $builder->select($query); 
    $builder->orderBy('p.id', 'ASC');
    if(!empty($limit) && (!empty($offset) || $offset == 0))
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
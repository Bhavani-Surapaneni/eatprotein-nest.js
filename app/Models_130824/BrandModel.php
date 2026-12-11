<?php namespace App\Models;

use CodeIgniter\Model;


class BrandModel extends Model{
    
  protected $table = 'brand';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['store_id','name','image_path','status'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = true;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($limit,$offset){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('brand cc');

    $builder->select('cc.*'); 
    
    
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
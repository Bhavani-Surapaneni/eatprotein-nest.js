<?php namespace App\Models;

use CodeIgniter\Model;


class UomModel extends Model{
    
  protected $table = 'uom';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['name'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
  
   
  public function getList(){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('uom mc');

       $query ="mc.*";
       $builder->distinct();
       $builder->select($query); 
     $query = $builder->get();
    
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    
    }

    return $result;
    }
  
 

}
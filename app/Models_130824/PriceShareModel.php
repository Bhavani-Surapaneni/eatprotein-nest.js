<?php namespace App\Models;

use CodeIgniter\Model;


class PriceShareModel extends Model{
    
  protected $table = 'price_share_config';
  
  protected $primaryKey = 'id';
  protected $allowedFields = [ 'app_amount', 'customer_cashback', 'referrer_bonus', 'delivery_charge', 'bag_charge', 'offer'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getServiceList($limit,$offset){
      
    $db = \Config\Database::connect();

    $builder = $db->table('price_share_config ps');
    
     $builder->select('ps.*');

    
    
    if(!empty($limit) &&  (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);

    $query = $builder->get();
    $result = array();
   
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
   
    }
    
    return $result;
}



 public function config(){
      
    $db = \Config\Database::connect();

    $builder = $db->table('price_share_config ps');
    
     $builder->select('ps.*');


    $query = $builder->get();
    $result = array();
  
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
    }
    
    return $result;
 }

  
}
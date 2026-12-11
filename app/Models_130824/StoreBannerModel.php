<?php namespace App\Models;

use CodeIgniter\Model;


class StoreBannerModel extends Model{
    
  protected $table = 'banner_store';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['name','store_id','description','web_url','image_path','type','status','latitude','longitude'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getBannerList($limit,$offset,$status,$storeId){
      
    $db = \Config\Database::connect();

    $builder = $db->table('banner_store b');

    $builder->select('b.*');   //,(select count(*) FROM city WHERE country_id=cc.id) as cityCount
    
    
     if(!empty($storeId))
    $builder->where('b.store_id',$storeId);
    
    if(!empty($status))
    $builder->where('b.status',$status);
    
    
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
  
}
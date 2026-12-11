<?php namespace App\Models;

use CodeIgniter\Model;


class PromoCodeModel extends Model{
    
  protected $table = 'promocode';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['store_id','name', 'code', 'location','offer_percentage','max_limit','unique_user', 'limit_apply', 'limit_count','used_count','start_date','end_date','days_limit','latitude','longitude','radius','min_order_value','number_of_claims','description','type','image_path','terms'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
  
  public function getList($limit,$offset,$type){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('promocode cc');

    $builder->select('cc.*'); 
    
    if(!empty($type)){
        $builder->where('cc.type',$type);  
    }
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    
    $builder->orderBy('cc.id','DESC');

    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
 
    }
    return $result;
}

public function getListByStore($limit,$offset,$type,$storeId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('promocode cc');

    $builder->select('cc.*'); 
    
    if(!empty($type)){
        $builder->where('cc.type',$type);  
    }
    
    if(!empty($storeId)){
        $builder->where('cc.store_id',$storeId);  
    }
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    
    $builder->orderBy('cc.id','DESC');

    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
 
    }
    return $result;
}


public function config($id){
      
    $db = \Config\Database::connect();

    $builder = $db->table('promocode ps');
    
    if(!empty($id)){
        $builder->where('ps.id',$id);  
    }
    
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
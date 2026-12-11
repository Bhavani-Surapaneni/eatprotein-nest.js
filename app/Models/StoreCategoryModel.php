<?php namespace App\Models;

use CodeIgniter\Model;


class StoreCategoryModel extends Model{
    
  protected $table = 'store_category';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['category_id','store_id','status'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = true;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($limit,$offset,$status,$sectionId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store_category cc');

    $builder->select('cc.*'); 
    
    if(!empty($sectionId)){
        $builder->where('cc.section_id',$sectionId);  
    }
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    $builder->orderBy('cc.sort_order','ASC');

    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    
    }
    return $result;
 }
 
 
 public function storeCategorylist($limit,$offset,$status,$sectionId,$storeId){
     
     
    $db = \Config\Database::connect();

    $builder = $db->table('store_category cc');

    $builder->select('cc.*,ssi.name,ssi.image_path,ssi.id as ssiId,ssi.status as sscStatus'); 
    
    
    $builder->join('sub_category ssi', "ssi.id = cc.category_id AND cc.store_id='$storeId'", 'left');
     $builder->join('category c', "c.id = ssi.category_id", 'left');
    
    if(!empty($sectionId)){
        $builder->where('cc.category_id',$sectionId);  
    }
    
    if(!empty($storeId)){
        $builder->where('cc.store_id',$storeId);  
    }
    
      $builder->where('cc.status',"YES");  
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    $builder->orderBy('c.id','ASC');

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
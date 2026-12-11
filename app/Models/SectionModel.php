<?php namespace App\Models;

use CodeIgniter\Model;


class SectionModel extends Model{
    
  protected $table = 'section';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['name','store_id','image_path','icon_path','sub_categories','sort_order','status'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getServiceList($limit,$offset,$status,$storeId){
      
    $db = \Config\Database::connect();

    $builder = $db->table('section ps');
    
     $builder->select('ps.*');

    
     if(!empty($status))
    $builder->where('ps.status',$status);  
    
     if(!empty($storeId))
    $builder->where('ps.store_id',$storeId);  
    
    
     $builder->orderBy('ps.sort_order',"ASC");  
    
    
    if(!empty($limit) &&  (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);

    $query = $builder->get();
    $result = array();
      $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      if($result){
          
        foreach ($result as $ccat) {
          $options = $this->getCategories( $ccat->id);
          $data[]= array("id"=>$ccat->id,"name"=>$ccat->name,"image_path"=>$ccat->image_path,"icon_path"=>$ccat->icon_path,"status"=>$ccat->status,
          "sub_categories"=>$ccat->sub_categories,"categories"=>$options);
        }
          
          
      }
    }
    
    return $data;
}



 public function activeList($limit,$offset,$storeId){
      
    $db = \Config\Database::connect();

    $builder = $db->table('section ps');
    
     $builder->select('ps.*');

 if(!empty($storeId))
    $builder->where('ps.store_id',$storeId);  
    
    
    $builder->where('ps.status','YES');  
    
     $builder->orderBy('ps.sort_order',"ASC");  
    
    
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

 public function getCategories($sectionId){
      
    $db = \Config\Database::connect();

    $builder = $db->table('category cc');

    $builder->select('cc.id,cc.name,cc.image_path');
    
     $builder->where('cc.status','YES'); 
     $builder->where('cc.section_id',$sectionId);  
     

    $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;
}
  
}
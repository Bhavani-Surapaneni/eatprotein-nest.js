<?php namespace App\Models;

use CodeIgniter\Model;


class SubCategoryModel extends Model{
    
  protected $table = 'sub_category';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['name','category_id','image_path','status'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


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

    $builder = $db->table('sub_category cc');

    $builder->select('cc.id,cc.name,cc.image_path,cc.category_id,c.name as categoryName');
    
    $builder->join('category c', 'c.id=cc.category_id','left');
    
     
     if(!empty($sectionId)){
         $builder->where('cc.category_id',$sectionId);  
     }
     
     

    $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;
}
  public function getStoreCategories($sectionId,$storeId){
      
      $db = \Config\Database::connect();

    $builder = $db->table('sub_category cc');

    $builder->select("cc.*,IFNULL(c.id, 'NO') as storeCategoryId, IFNULL(c.status, 'NO') as storeCategoryStatus");
    
    $builder->join('store_category c', "c.category_id=cc.id AND c.store_id='$storeId'",'left');
    
     
     if(!empty($sectionId)){
         $builder->where('cc.category_id',$sectionId);  
     }
     
     
    $builder->groupby("cc.id");
  $query = $builder->get();
  
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;

  }
  
   public function getEnabledStoreCategories($sectionId,$storeId){
      
      $db = \Config\Database::connect();

    $builder = $db->table('store_category c');

    $builder->select("cc.*,IFNULL(c.id, 'NO') as storeCategoryId, IFNULL(c.status, 'NO') as storeCategoryStatus");
    
    $builder->join('sub_category cc', "cc.id=c.category_id AND c.store_id='$storeId'",'left');
    
     
     if(!empty($sectionId)){
         $builder->where('cc.category_id',$sectionId);  
     }
     
     $builder->where("c.status='YES'");  
     
    $builder->groupby("c.id");
  $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;

  }
}
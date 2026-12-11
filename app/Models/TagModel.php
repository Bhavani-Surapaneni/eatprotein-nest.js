<?php namespace App\Models;

use CodeIgniter\Model;


class TagModel extends Model{
    
  protected $table = 'tag';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['name','image_path','type','sort_order','status'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getServiceList($limit,$offset,$status,$sCatId,$type){
      
    $db = \Config\Database::connect();

    $builder = $db->table('tag ps');
    
     $builder->select('ps.*');

    
     if(!empty($status))
    $builder->where('ps.status',$status);  
    
    if(!empty($type))
    $builder->where('ps.type',$type);  
    
     if(!empty($sCatId))
    $builder->where('ps.store_category_id',$sCatId);  
    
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




 public function getCategoryTags($categoryId){
      
    $db = \Config\Database::connect();

    $builder = $db->table('tag ps');
    
     $query ="ps.*";
     
     if(!empty($categoryId)){
         $query =$query.",IFNULL(w.id, 'NO') as categoryTagId";
         $builder->join('category_tag w', "w.tag_id = ps.id AND w.category_id =$categoryId", 'left');
    }else{
        $query =$query.", 'NO' as categoryTagId";
    }
     $builder->where('ps.type',"CATEGORY");  
     $builder->select($query);
 $builder->groupBy('ps.id');
    $query = $builder->get();
    $result = array();
  
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    
    }
    
    return $result;
}


 public function getProductTags($productId){
      
    $db = \Config\Database::connect();

    $builder = $db->table('tag ps');
    
     $query ="ps.*";
     
     if(!empty($productId)){
         $query =$query.",IFNULL(w.id, 'NO') as productTagId";
         $builder->join('product_tag w', "w.tag_id = ps.id AND w.product_id =$productId", 'left');
    }else{
        $query =$query.", 'NO' as productTagId";
    }
      $builder->where('ps.type',"PRODUCT");  
     $builder->select($query);
 $builder->groupBy('ps.id');
    $query = $builder->get();
    $result = array();
  
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    
    }
    
    return $result;
}

 public function getStoreTags($storeId){
      
    $db = \Config\Database::connect();

    $builder = $db->table('tag ps');
    
     $query ="ps.*";
     
     if(!empty($storeId)){
         $query =$query.",IFNULL(w.id, 'NO') as storeTagId";
         $builder->join('store_tag w', "w.tag_id = ps.id AND w.store_id =$storeId", 'left');
    }else{
        $query =$query.", 'NO' as storeTagId";
    }
      $builder->where('ps.type',"STORE");  
     $builder->select($query);
 $builder->groupBy('ps.id');
    $query = $builder->get();
    $result = array();
  
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    
    }
    
    return $result;
}


 public function activeList($limit,$offset){
      
    $db = \Config\Database::connect();

    $builder = $db->table('section ps');
    
     $builder->select('ps.*');

    
    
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

  
}
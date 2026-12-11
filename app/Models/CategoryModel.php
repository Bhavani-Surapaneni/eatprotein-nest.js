<?php namespace App\Models;

use CodeIgniter\Model;


class CategoryModel extends Model{
    
  protected $table = 'category';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['name','image_path','sort_order','status'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($limit,$offset,$status,$sectionId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('category cc');

    $builder->select('cc.*'); 
    
    if(!empty($status)){
        $builder->where('cc.status',$status);
    }
    
    $builder->orderBy('cc.sort_order',"ASC");  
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

 public function getCategories($limit,$offset){
      
    $db = \Config\Database::connect();

    $builder = $db->table('complaint_category cc');

    $builder->select('cc.id,cc.name');   //,(select count(*) FROM city WHERE country_id=cc.id) as cityCount
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);

    $query = $builder->get();
    $result = array();
  //  $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      
    //   if($result){
          
    //     foreach ($result as $ccat) {
    //       $options = $this->getCategories( $ccat->id);
    //       $data[]= array("id"=>$ccat->id,"name"=>$ccat->name,"options"=>$options);
    //     }
          
          
    //   }
    }
    return $result;
}

public function getOptions($catId){
      
    $db = \Config\Database::connect();

    $builder = $db->table('cc_options cc');

    $builder->select('cc.id,cc.name,cc.description');   //,(select count(*) FROM city WHERE country_id=cc.id) as cityCount
    
  if(!empty($catId))
    $builder->where('cc.cc_id',$catId);  

    $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      if($result){
           return $result;
      }
    }
   
   return null;
}
  
}
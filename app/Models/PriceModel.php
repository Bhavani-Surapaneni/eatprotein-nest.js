<?php namespace App\Models;

use CodeIgniter\Model;


class PriceModel extends Model{
    
  protected $table = 'product_price';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['product_id','store_id','quantity','qty','measure','price','offer_price','offer','c_gst','s_gst','status','min_quantity','max_quantity','min_measure','max_measure','gsp_percentage','purchase_price','mrp'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($limit,$offset,$productId,$storeId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('product_price cc');

    $builder->select('cc.*'); 
    
    if(!empty($productId)){
        $builder->where('cc.product_id',$productId);  
    }
    
    
     if(!empty($storeId)){
        $builder->where('cc.store_id',$storeId);  
    }
    
    
    //if(!empty($limit) && !empty($offset))
   // $builder->limit($limit,$offset);

    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
   
    }
    return $result;
}

 public function setStatus($id,$status){
      
     
    $db = \Config\Database::connect();
    
    $builder = $db->table('product_price cc');
    
    $builder->set('status', $status);
    $builder->where('cc.id', $id);
    $result =  $builder->update(); 
    
    return $result;
}


  
}
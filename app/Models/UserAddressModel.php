<?php namespace App\Models;

use CodeIgniter\Model;


class UserAddressModel extends Model{
    
  protected $table = 'user_address';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['user_id','flat_apartment','place_id','address','pincode','area','location','latitude','longitude','city','state','status','type','name','phone', 'landmark'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getAddressList($limit,$offset,$status,$city,$state,$area,$userId, $landmark){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user_address ps');

    $builder->select('ps.*');   //,(select count(*) FROM city WHERE country_id=cc.id) as cityCount
    
    
     if(!empty($status))
    $builder->where('ps.status',$status);  
    
     if(!empty($city))
    $builder->where('ps.city',$city); 
    
      if(!empty($state))
    $builder->where('ps.state',$state); 
    
      if(!empty($area))
    $builder->where('ps.area',$area); 
    
      if(!empty($userId))
    $builder->where('ps.user_id',$userId); 
    
    if(!empty($landmark))
    $builder->where('ps.landmark',$landmark); 
    
   
    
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


 public function getAddress($addrId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user_address ps');

    $builder->select('ps.*'); 
    

    
      if(!empty($addrId))
    $builder->where('ps.id',$addrId); 

    $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
    
      $result = $query->getRow();
    }
    
    return $result;
}
  
}
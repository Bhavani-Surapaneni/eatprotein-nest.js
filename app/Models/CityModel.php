<?php namespace App\Models;

use CodeIgniter\Model;


class CityModel extends Model{
    
  protected $table = 'city';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['name','country_id','state_id','latitude','longitude','status'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = true;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getCityList($limit,$offset,$stateId,$status){
      
    $db = \Config\Database::connect();

    $builder = $db->table('city cc');

    $builder->select('cc.*');   //,(select count(*) FROM city WHERE country_id=cc.id) as cityCount
    
    
     if(!empty($status))
    $builder->where('cc.status',$status);  
    
      if(!empty($stateId))
    $builder->where('cc.state_id',$stateId);  
    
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
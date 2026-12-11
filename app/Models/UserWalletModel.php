<?php namespace App\Models;

use CodeIgniter\Model;


class UserWalletModel extends Model{
    
  protected $table = 'user_wallet';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['available_total','user_id'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  public function getWalletAmount($userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_wallet uc');
        
    

    $builder->select('uc.*'); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      if(!empty($result)){
          return $result[0]->available_total;
      }
    }
    return "0";
}
  
}
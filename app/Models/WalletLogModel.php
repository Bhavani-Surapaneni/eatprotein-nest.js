<?php namespace App\Models;

use CodeIgniter\Model;


class WalletLogModel extends Model{
    
  protected $table = 'wallet_transaction';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['wallet_id', 'user_id', 'amount', 'reason', 'ref_id','type', 'note'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
   public function getWalletTransactions($userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('wallet_transaction uc');
        
    

    $builder->select('uc.*'); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
    
   $builder->orderBy('uc.created_at','DESC');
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
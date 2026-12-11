<?php namespace App\Models;

use CodeIgniter\Model;


class UserPromoCodeModel extends Model{
    
  protected $table = 'user_promocode';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['user_id', 'promo_id','user_phone'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  

  
}
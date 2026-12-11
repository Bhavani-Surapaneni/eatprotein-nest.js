<?php namespace App\Models;

use CodeIgniter\Model;


class CouponUsageModel extends Model{
    
  protected $table = 'new_user_coupon_usage';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['user_id', 'phone', 'coupon_code'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = true;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  

}
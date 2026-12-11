<?php namespace App\Models;

use CodeIgniter\Model;


class PaymentUtilModel extends Model{
    
  protected $table = 'payment_util';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['order_id', 'store_id', 'amount', 'date'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  
}
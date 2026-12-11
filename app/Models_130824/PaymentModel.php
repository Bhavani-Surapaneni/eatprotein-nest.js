<?php namespace App\Models;

use CodeIgniter\Model;


class PaymentModel extends Model{
    
  protected $table = 'payment';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['dated', 'store_id', 'orders_count', 'orders_amount', 'fo_payment', 'app_payment', 'store_payment'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  

  
}
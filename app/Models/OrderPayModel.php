<?php namespace App\Models;

use CodeIgniter\Model;


class OrderPayModel extends Model{
    
  protected $table = 'order_payment';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['order_id', 'pay_mode', 'pay_partner', 'amount', 'ref_id', 'notes'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  

  
}
<?php namespace App\Models;

use CodeIgniter\Model;


class OrderAddressModel extends Model{
    
  protected $table = 'order_address';
  
  protected $primaryKey = 'id';
  protected $allowedFields = [ 'order_id', 'address', 'landmark', 'latitude', 'longitude'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
}
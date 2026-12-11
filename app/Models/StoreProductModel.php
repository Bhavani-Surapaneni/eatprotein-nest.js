<?php namespace App\Models;

use CodeIgniter\Model;


class StoreProductModel extends Model{
    
  protected $table = 'store_product';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['store_id', 'category_id', 'product_id', 'product_availability','stock_availability','status','avg_rating'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
}
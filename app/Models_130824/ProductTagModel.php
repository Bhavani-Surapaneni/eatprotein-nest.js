<?php namespace App\Models;

use CodeIgniter\Model;


class ProductTagModel extends Model{
    
  protected $table = 'product_tag';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['tag_id', 'product_id', 'store_id'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
}
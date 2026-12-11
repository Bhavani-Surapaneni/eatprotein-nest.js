<?php namespace App\Models;

use CodeIgniter\Model;


class ProductTagModel extends Model{
    
  protected $table = 'category_tag';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['tag_id', 'category_id'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
}
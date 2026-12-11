<?php namespace App\Models;

use CodeIgniter\Model;


class StoreTagModel extends Model{
    
  protected $table = 'store_tag';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['tag_id','store_id'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
}
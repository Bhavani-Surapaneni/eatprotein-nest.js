<?php namespace App\Models;

use CodeIgniter\Model;


class StoreRecentModel extends Model{
    
  protected $table = 'user_recent_view';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['store_id', 'user_id'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
}
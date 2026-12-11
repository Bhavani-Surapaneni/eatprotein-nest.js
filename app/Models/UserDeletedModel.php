<?php namespace App\Models;

use CodeIgniter\Model;


class UserDeletedModel extends Model{
    
  protected $table = 'user_deleted';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['phone'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = true;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
}
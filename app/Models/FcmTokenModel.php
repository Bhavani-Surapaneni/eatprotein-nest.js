<?php namespace App\Models;

use CodeIgniter\Model;


class FcmTokenModel extends Model{
    
  protected $table = 'fcm_auth_token';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['token','expires_in'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = true;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
}
<?php namespace App\Models;

use CodeIgniter\Model;


class StoreRatingModel extends Model{
    
  protected $table = 'store_rating';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['store_id', 'user_id','rating','comments'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
}
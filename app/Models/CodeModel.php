<?php namespace App\Models;

use CodeIgniter\Model;


class CodeModel extends Model{
    
  protected $table = 'unique_code';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['ref_code'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = true;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
}
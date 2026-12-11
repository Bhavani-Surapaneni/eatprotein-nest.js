<?php namespace App\Models;

use CodeIgniter\Model;


class StoreSectionCatModel extends Model{
    
  protected $table = 'section_store_id';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['store_id', 'store_section_id', 'store_category_id','status'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  
}
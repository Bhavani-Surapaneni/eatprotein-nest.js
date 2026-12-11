<?php namespace App\Models;

use CodeIgniter\Model;


class AppVersionModel extends Model{
    
  protected $table = 'app_version';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['android_version','android_employee_version', 'ios_version', 'ios_employee_version'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getAppVersionInfo(){
      
    $db = \Config\Database::connect();

    $builder = $db->table('app_version');
    
     $builder->select("*");



    $query = $builder->get();
    $result=null; //= array()
  
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
    
    }
    
    return $result;
}

  
}
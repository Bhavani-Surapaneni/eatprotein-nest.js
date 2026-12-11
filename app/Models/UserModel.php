<?php namespace App\Models;

use CodeIgniter\Model;


class UserModel extends Model{
    
  protected $table = 'user';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['referralcode','name','phone','password','email','role_id','image_path','super_user_id','organization_id','refer_by','referrer_code','notification_token','os_type','platform','device_meta','status','city','db_latitude','db_longitude','db_status','fo_share','radius','db_rating'];

  protected $beforeInsert = ['beforeInsert'];
  protected $beforeUpdate = ['beforeUpdate'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  
  

  protected function beforeInsert(array $data){
    $data = $this->passwordHash($data);
    return $data;
  }

  protected function beforeUpdate(array $data){
    $data = $this->passwordHash($data);
    return $data;
  }


  protected function passwordHash(array $data){
    if(isset($data['data']['password']))
      $data['data']['password'] = password_hash($data['data']['password'], PASSWORD_DEFAULT);

    return $data;
  }
  
  
  public function login($userName,$password){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user u');
    
    $builder->where("(u.email = '$userName'  OR u.phone = '$userName')");

    $builder->select('u.id,u.name,u.email,u.phone,u.password,u.referralcode,u.image_path,u.role_id,r.name as roleName,u.organization_id as orgId, s.name as storeName,s.image_path as storeImage');  

    $builder->join('role r', 'r.id = u.role_id', 'left');
     $builder->join('store s', 's.id = u.organization_id', 'left');
    

    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
      $result = $query->getRow();
     
      if(password_verify($password, $result->password)){
           
          unset($result->password);
            
           return $result;
      }else{
        return "Password doest not match";  
      }
    }else{
        return "User does not exist"; 
    }
    
}

 public function checkPassword($userId,$password){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user u');
    
    $builder->where("(u.id = '$userId')"); //AND u.role_id=$role

    $builder->select('u.id,u.name,u.password');  

    $builder->join('role r', 'r.id = u.role_id', 'left');

    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
      $result = $query->getRow();
     
      if(password_verify($password, $result->password)){
           
          unset($result->password);
            
           return $result;
      }else{
        return "Password doest not match";  
      }
    }else{
        return "User does not exist"; 
    }
    
}


 public function checkUser($userName){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user u');
    
    $builder->where("(u.email = '$userName'  OR u.phone = '$userName') AND u.role_id=5");

    $builder->select('u.id,u.name,u.email,u.phone,u.image_path,u.referralcode,u.password,u.role_id,r.name as roleName,u.organization_id as orgId');  

    $builder->join('role r', 'r.id = u.role_id', 'left');

    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
      $result = $query->getRow();
     unset($result->password);
      return $result;
     
    }else{
        return "User does not exist"; 
    }
    
}

 public function checkEmployeeExist($userName){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user u');
    
    $builder->where("(u.email = '$userName'  OR u.phone = '$userName') AND NOT u.role_id=5");

    $builder->select('u.id,u.name,u.email,u.phone,u.image_path,u.referralcode,u.password,u.role_id,r.name as roleName,u.organization_id as orgId');  

    $builder->join('role r', 'r.id = u.role_id', 'left');

    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
      $result = $query->getRow();
     unset($result->password);
      return $result;
     
    }else{
        return "User does not exist"; 
    }
    
}


public function checkUserStore($userName){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user u');
    
    $builder->where("(u.email = '$userName'  OR u.phone = '$userName')"); // AND u.role_id=4 consder all employees -- BK

    $builder->select('u.id,u.name,u.email,u.phone,u.image_path,u.referralcode,u.password,u.role_id,r.name as roleName,u.organization_id as orgId');  

    $builder->join('role r', 'r.id = u.role_id', 'left');

    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
      $result = $query->getRow();
     unset($result->password);
      return $result;
     
    }else{
        return "User does not exist"; 
    }
    
}

public function checkReferUser($referCode){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user u');
    
    $builder->where("(u.referralcode = '$referCode')");

    $builder->select('u.id,u.name');  

    $builder->join('role r', 'r.id = u.role_id', 'left');

    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
      $result = $query->getRow();
     unset($result->password);
      return $result;
     
    }else{
        return null; 
    }
    
}


public function getRefUser($userId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('user u');
    
    $builder->where("(u.id = '$userId')");

    $builder->select('u.refer_by');  

    $query = $builder->get();
    $result = array();
    if(!empty( $query->getRow()))
    {
    
     $result = $query->getRow();
     unset($result->password);
     return $result;
     
    }else{
        return null; 
    }
    
}


  public function getUsers($id,$role,$limit,$offset,$status,$orgId,$superUserId){
      
      
      
    $db = \Config\Database::connect();

    $builder = $db->table('user u');

    // if(!empty($role))
    // $builder->where('u.role_id',$role);  
    
    if(!empty($id))
    $builder->where('u.id',$id); 
    
     if(!empty($role))
    $builder->where('u.role_id',$role);  
    
     if(!empty($orgId))
    $builder->where('u.organization_id',$orgId);  
    
    if(!empty($superUserId))
    $builder->where('u.super_user_id',$superUserId);    

    $builder->select("u.id,u.os_type,u.name,u.email,u.phone,u.created_at as created_date,u.super_user_id as fid,IFNULL(u.city,'N/A') as city,u.image_path,u.referralcode,u.role_id,u.status, IFNULL(od.name,'N/A') as orgName,od.id as orgId, od.image_path as orgImage, r.name as roleName,IFNULL(u.name,'N/A') as franchiseOwner, u.fo_share,u.radius,u.db_latitude as latitude,u.db_longitude as longitude,u.db_status"); 
    
    $builder->join('store od', 'od.id = u.organization_id', 'left');
    
     $builder->join('role r', 'r.id = u.role_id', 'left');
     
     //$builder->join('user su', 'su.id = u.super_user_id', 'left');
    
    

    if(!empty($limit) && (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);
    
   

    $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
       
      $result = $query->getResult();
    }
    

    return $result;
}


 public function getNearbyUsers($latitude,$longitude,$city,$superUserId,$roleId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user s');
    
    //COUNT(so.id) as ordersCount,

    $builder->select("s.id,s.name,s.phone,s.db_status,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(s.db_latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(s.db_latitude)*pi()/180) *POWER(SIN(($longitude-s.db_longitude)*pi()/180/2), 2)))),2) as distance"); 
    
   // $builder->where("s.role_id","7");
   
  //  $builder->join('store_order so', 'so.assigned_boy_id = s.id AND so.dated=CURDATE()', 'left'); // -BK Need to check user Role and ad condition.
    
    
   if(!empty($superUserId))
    $builder->where('u.super_user_id',$superUserId);  
    
    
    if(!empty($roleId)){
    $builder->where('s.role_id',$roleId); 
    if($roleId==7){ //Nee to configure this role ID
        $builder->where('s.db_status','AVAILABLE'); 
    }
    }
    
    
    
    if(!empty($city))
    $builder->where("s.city",$city);
    
    $builder->where("s.status","ACTIVE");

    $builder->having('distance <= 5'); // STANDARD distance from store to DB
    
    $query = $builder->get();
   // $db->getLastQuery();
   // $query = $db->getLastQuery();
//echo (string) $query;
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      if(!empty($result))
      return $result;    
    }
    return null;
}

  
}
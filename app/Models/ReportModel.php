<?php namespace App\Models;

use CodeIgniter\Model;


class ReportModel extends Model{
    
  protected $table = 'transaction_log';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['ref_code','user_id','process_by_id','super_user_id', 'amount', 'provider', 'entry_type', 'page', 'page_option', 'transaction_meta', 'wallet_closing', 'comments', 'r_charges', 'd_charges', 'admin_charges', 'transaction_date'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = true;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($limit,$offset,$status,$useId,$page,$tDate,$startDate,$endDate,$entryType,$loginId){
      
  
      
    $db = \Config\Database::connect();

    $builder = $db->table('transaction_log cc');

    $builder->select('cc.*,u.name as userName');
    
     $builder->join('user u', 'u.id = cc.user_id', 'left');
    
    
     if(!empty($status))
    $builder->where('cc.status',$status);  
    
      if(!empty($useId))
    $builder->where('cc.user_id',$useId);
    
    
    if(!empty($loginId))
    $builder->where('cc.process_by_id',$loginId);
    
    // if(!empty($loginId))
    // $builder->where('cc.process_by_id',$useId);
    
       if(!empty($page))
    $builder->where('cc.page',$page);
    
       if(!empty($tDate))
    $builder->where('cc.transaction_date',$tDate);
    
          if(!empty($startDate) && !empty($endDate)){
               $builder->where("DATE_FORMAT(cc.transaction_date,'%Y-%m-%d') >='$startDate'");
               $builder->where("DATE_FORMAT(cc.transaction_date,'%Y-%m-%d') <='$endDate'");
          }
   
    
     if(!empty($entryType))
    $builder->where('cc.entry_type',$entryType);
    
    if(!empty($limit) &&  (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);
     $builder->orderBy('cc.id', 'DESC');   
    
    $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    
    return $result;
}


public function getRecord($refId){
      
  
      
    $db = \Config\Database::connect();

    $builder = $db->table('transaction_log cc');

    $builder->select('cc.*');
    
      if(!empty($refId))
    $builder->where('cc.ref_code',$refId);
 
    
    $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    
    return $result;
}

  public function getAllList(){
      
  
      
    $db = \Config\Database::connect();

    $builder = $db->table('transaction_log cc');

    $builder->select('cc.*');
    
    $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    
    return $result;
}


public function getRetailerReport($retailer_id,$range,$type){
    
     $db = \Config\Database::connect();

    $builder = $db->table('transaction_log t');

     $sql ="IFNULL(sum(t.amount),0) as total, COUNT(t.id) as TransactionsCount ";   
    
    if(strcmp($range, 'today') == 0){
         $builder->where('date(t.transaction_date)= CURDATE()'); 
    }else if(strcmp($range, 'yesterday') == 0){
         $builder->where('date(t.transaction_date)= CURDATE()-1'); 
    }else if(strcmp($range, 'lastweek') == 0){
         $builder->where('YEARWEEK(t.transaction_date)=YEARWEEK(NOW())-1'); 
    }else if(strcmp($range, 'lastmonth') == 0){
         $builder->where('MONTH(t.transaction_date)=MONTH(curdate())-1'); 
    }else if(strcmp($range, 'threemonth') == 0){
         $builder->where('MONTH(t.transaction_date)=MONTH(curdate())-3'); 
    }else if(strcmp($range, 'sixmonth') == 0){
         $builder->where('MONTH(t.transaction_date)=MONTH(curdate())-6'); 
    }else if(strcmp($range, 'year') == 0){
         $builder->where('MONTH(t.transaction_date)=MONTH(curdate())-12'); 
    }
    
    
    
     if(!empty($retailer_id))
    $builder->where('t.process_by_id',$retailer_id);
    
    if(!empty($type))
    $builder->where('t.entry_type',$type);
    
    $builder->select($sql); 
    
    $query = $builder->get();
    
    $result = array();
     if($builder->countAll() > 0)
    {
      $result = $query->getResult();
       return $result[0];
     
    }
    return $result;
    
  
    
}

public function getAdminReport($range,$type){
    
     $db = \Config\Database::connect();

    $builder = $db->table('transaction_log t');

     $sql ="IFNULL(sum(t.amount),0) as total, COUNT(t.id) as TransactionsCount ";   
    
    if(strcmp($range, 'today') == 0){
         $builder->where('date(t.transaction_date)= CURDATE()'); 
    }else if(strcmp($range, 'yesterday') == 0){
         $builder->where('date(t.transaction_date)= CURDATE()-1'); 
    }else if(strcmp($range, 'lastweek') == 0){
         $builder->where('YEARWEEK(t.transaction_date)=YEARWEEK(NOW())-1'); 
    }else if(strcmp($range, 'lastmonth') == 0){
         $builder->where('MONTH(t.transaction_date)=MONTH(curdate())-1'); 
    }else if(strcmp($range, 'threemonth') == 0){
         $builder->where('MONTH(t.transaction_date)=MONTH(curdate())-3'); 
    }else if(strcmp($range, 'sixmonth') == 0){
         $builder->where('MONTH(t.transaction_date)=MONTH(curdate())-6'); 
    }else if(strcmp($range, 'year') == 0){
         $builder->where('MONTH(t.transaction_date)=MONTH(curdate())-12'); 
    }
    
    
    if(!empty($type))
    $builder->where('t.entry_type',$type);
    
    $builder->select($sql); 
    
    $query = $builder->get();
    
    $result = array();
     if($builder->countAll() > 0)
    {
      $result = $query->getResult();
       return $result[0];
     
    }
    return $result;
  
}


public function getUsersCount($role){
    
     $db = \Config\Database::connect();

    $builder = $db->table('user t');

     $sql ="COUNT(t.id) as usersCount";
    
    
    if(!empty($role))
    $builder->where('t.role_id',$role);
    
    $builder->select($sql); 
    
    $query = $builder->get();
    
    $result = array();
     if($builder->countAll() > 0)
    {
      $result = $query->getResult();
       return $result[0]->usersCount;
     
    }
    return $result;
  
}



// public function getPeriodicSaleReport($store_id,$range){
    
//     $sql ="";
//     if(strcmp($range, 'today') == 0){
//     $sql ="select store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND date(orders.dated)= CURDATE() AND orders.store_id IN ($store_id)";    
//     }else if(strcmp($range, 'yesterday') == 0){
//     $sql ="select store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND date(orders.dated)= CURDATE()-1 AND orders.store_id IN ($store_id)";    
//     }else if(strcmp($range, 'lastweek') == 0){
//     $sql ="SELECT store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND YEARWEEK(orders.dated)=YEARWEEK(NOW())-1 AND orders.store_id IN ($store_id)";    
//     }else if(strcmp($range, 'lastmonth') == 0){
//     $sql ="SELECT store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND MONTH(orders.dated)=MONTH(curdate())-1 AND orders.store_id IN ($store_id)";    
//     }else if(strcmp($range, 'total') == 0){
//     $sql ="SELECT store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND orders.store_id IN ($store_id)";    
//     }else if(strcmp($range, 'CODtotal') == 0){
//     $sql ="SELECT store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND orders.payment_mode='COD' AND store_id IN ($store_id)";    
//     }else if(strcmp($range, 'PAYTMtotal') == 0){
//     $sql ="SELECT store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND orders.payment_mode='PAY_TM' AND store_id IN ($store_id)";    
//     }else if(strcmp($range, 'CARDtotal') == 0){
//     $sql ="SELECT store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND orders.payment_mode='CARD' AND store_id IN ($store_id)";    
//     }else if(strcmp($range, 'SWIPEtotal') == 0){
//     $sql ="SELECT store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND orders.payment_mode='SWIPE' AND store_id IN ($store_id)";    
//     }else if(strcmp($range, 'INPROGRESStotal') == 0){
//     $sql ="SELECT store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND orders.order_status=7 AND store_id IN ($store_id)";
//     }else if(strcmp($range, 'COMPLETEDtotal') == 0){
//     $sql ="SELECT store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND orders.order_status=4 AND store_id IN ($store_id)";
//     }else if(strcmp($range, 'CANCELLEDtotal') == 0){
//     $sql ="SELECT store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND orders.order_status=5 AND store_id IN ($store_id)";
//     }else if(strcmp($range, 'ORDERStotal') == 0){
//     $sql ="SELECT store.name AS StoreName,IFNULL(sum(orders.total),0) as total,sum(orders.final_amount) as final_amount,COUNT(orders.id) as OrdersCount,store.id as store_id FROM orders,store WHERE orders.store_id=store.id AND orders.store_id IN ($store_id)";
//     }

    
//     $query = $this->db->query($sql);
    
//     $result = array();
//     if($query->num_rows() > 0)
//          {
//              //$result = $query->result_array();
//               $result = $query->row();
            
//     }
//          return $result;
    
// }
  
}
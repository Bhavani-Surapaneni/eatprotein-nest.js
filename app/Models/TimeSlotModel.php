<?php namespace App\Models;

use CodeIgniter\Model;
date_default_timezone_set("Asia/Kolkata");

class TimeSlotModel extends Model{
    
  protected $table = 'time_slot';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['start_time','end_time','max_orders','buffer_time','duration','delay','store_id','delivery_type','status','updated_by'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getServiceList($limit,$offset,$status,$sCatId){
      
    $db = \Config\Database::connect();

    $builder = $db->table('time_slot ps');
    
     $builder->select('ps.*');

    $query = $builder->get();
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    
    return $result;
}


  public function config($storeId){
      
    $db = \Config\Database::connect();

    $builder = $db->table('time_slot ps');
    
    if(!empty($storeId)){
        $builder->where('ps.store_id',$storeId);  
    }
    
     $builder->select('ps.*');

    $query = $builder->get();
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
    }
    
    return $result;
}





 public function timeSlots($storeId){
    
    $ReturnArray = array();
   
    
    $today = date("Y-m-d");
    $tomorrow = date("Y-m-d", strtotime(' +1 day'));
    $nextTomorrow = date("Y-m-d", strtotime(' +2 day'));
    
   
    
    $now = strtotime(date("Y-m-d H:i"));
    
    
    $todaySlots = $this->availableSlots($now,$today,"today",$storeId);
    $tomorrowSlots = $this->availableSlots($now,$tomorrow,"selected",$storeId);
    $nextTomorrowSlots = $this->availableSlots($now,$nextTomorrow,"selected",$storeId);
    
    if(!empty($todaySlots)){
        $ReturnArray[] = array("slot"=>"Today","date"=>$today,"slots"=>$todaySlots);
    }
    
     if(!empty($tomorrowSlots)){
        $ReturnArray[] = array("slot"=>"Tomorrow / ".date("l",strtotime($tomorrow)),"date"=>$tomorrow,"slots"=>$tomorrowSlots);
    }

    if(!empty($nextTomorrowSlots)){
         $ReturnArray[] = array("slot"=>date("D d M, Y",strtotime($nextTomorrow)),"date"=>$nextTomorrow,"slots"=>$nextTomorrowSlots);
    }
  
  
    return $ReturnArray;
}


public function availableSlots($now,$dateSelected,$filter,$storeId){
    
    $ReturnArray = array();
    
    $Duration = 120;
    $Deley = 0;
    $BufferTime = 60;
    $maxOrders = 15;
    
   $timeSlots = $this->activeTimeSlot($storeId);
    
    $StartTime    = strtotime ($dateSelected." 07:00");
    $EndTime      = strtotime ($dateSelected." 18:00"); 

  if($timeSlots!=null && !empty($timeSlots)){
      $Duration = $timeSlots->duration;
      $Deley = $timeSlots->delay;
      $BufferTime = $timeSlots->buffer_time;
      $maxOrders = $timeSlots->max_orders;
      
      
       $StartTime    = strtotime ($dateSelected." ".$timeSlots->start_time);
       $EndTime      = strtotime ($dateSelected." ".$timeSlots->end_time); 
  }
  
  
    $AddMins  = (($Duration * 60)+($Deley * 60));
    
 
    
   while ($StartTime < $EndTime) //Run loop
    {
      
        
        $sTime = date ("g:i A", $StartTime);
        $eTime = date('g:i A',strtotime('+'.$Duration.' minutes',$StartTime));
        
      //  $bookedOrders = $this->getSlotOrdersCount($dateSelected,"15:20");
      
      $bookedOrders =0;
      
      
      
      $db = \Config\Database::connect();
      

      $nextSlotStartTime = strtotime ($dateSelected." ".date("H:i",strtotime('+'.$Duration.' minutes',$StartTime)));
      $slotTime =strtotime ($dateSelected." ".date("H:i",$now));
      
    //   if(strcmp($filter,"today")==0){
    //       $slotTime    = strtotime ($dateSelected." ".date("H:i",$now));
    //       $query = $db->query("SELECT COUNT(*) as slotOrdersCount FROM user_order WHERE slot_date ='$dateSelected' AND '".date("H:i",$slotTime)."' BETWEEN slot_start_time AND slot_end_time AND slot_end_time >= '".date("H:i",$nextSlotStartTime)."'");
         
    //   }else{
    //       $slotTime =strtotime ($dateSelected." ".date("H:i",$StartTime));
    //       $slotEndTime =strtotime ($dateSelected." ".date("H:i",strtotime('+'.$Duration.' minutes',$StartTime)));
    //       $query = $db->query("SELECT COUNT(*) as slotOrdersCount FROM user_order WHERE slot_date ='$dateSelected' AND (slot_start_time<='".date("H:i",$slotTime)."' AND '".date("H:i",$slotEndTime)."' <= slot_end_time)");
         
    //   }
      
      $timeRange =$sTime." - ".$eTime;
     //  $query = $db->query("SELECT COUNT(*) as slotOrdersCount FROM user_order WHERE slot_date ='$dateSelected' AND slot_time = '$timeRange'");
     /*  if(strcmp($filter,"today")==0){
           $slotTime    = strtotime ($dateSelected." ".date("H:i",$now));
           $query = $db->query("SELECT COUNT(*) as slotOrdersCount FROM user_order WHERE slot_date ='$dateSelected' AND slot_time = '$timeRange'");
         
      }else{
          $slotTime =strtotime ($dateSelected." ".date("H:i",$StartTime));
          $slotEndTime =strtotime ($dateSelected." ".date("H:i",strtotime('+'.$Duration.' minutes',$StartTime)));
          $query = $db->query("SELECT COUNT(*) as slotOrdersCount FROM user_order WHERE slot_date ='$dateSelected' AND (slot_start_time<='".date("H:i",$slotTime)."' AND '".date("H:i",$slotEndTime)."' <= slot_end_time)");
         
      }*/
      

      
     // echo date("Y-m-d H:i",$slotTime);
      
      // COUNT(*) as slotOrdersCount
      
      
     // $query = $db->query("SELECT slot_start_time,slot_end_time,slot_date FROM user_order WHERE slot_date ='$dateSelected' AND '".date("H:i",$slotTime)."' BETWEEN slot_start_time AND slot_end_time AND slot_end_time >= '".date("H:i",$nextSlotStartTime)."'"); // slot_date ='$dateSelected' AND
  //  $query = $db->query("SELECT slot_start_time,slot_end_time,slot_date FROM user_order WHERE slot_date ='$dateSelected' AND (slot_start_time<='".date("H:i",$slotTime)."' AND '".date("H:i",$slotTime)."' <= slot_end_time) AND slot_end_time>= '".date("H:i",$nextSlotStartTime)."'");
  //  echo "\nSELECT slot_start_time,slot_end_time,slot_date FROM user_order WHERE slot_date ='$dateSelected' AND (slot_start_time<='".date("H:i",$slotTime)."' AND '".date("H:i",$slotTime)."' <= slot_end_time) AND slot_end_time>= '".date("H:i",$nextSlotStartTime)."'";
  
    //  $result =  $query->getResult();
   
    //   if(!empty($result)){
    //       $bookedOrders =$result[0]->slotOrdersCount; 
    //      //$bookedOrders =$result[0];
    //   }
        
        
        if($bookedOrders < $maxOrders){
            if(date("Y-m-d H:i",$StartTime) > date("Y-m-d H:i",$now)){
             $ReturnArray[] = array("slotTime"=>date("Y-m-d H:i",$slotTime),"slotDate"=>$dateSelected,"startTime"=>$sTime,"endTime"=>$eTime,"slotType"=>"SCHEDULED","bufferTime"=>$BufferTime,"now"=>date("Y-m-d H:i",$now),"sTime"=>date("H:i",$StartTime),"eTime"=>date("H:i",strtotime('+'.$Duration.' minutes',$StartTime)),"maxOrders"=>$maxOrders,"ordersPlaced"=>$bookedOrders);
             
         }
         // between start and end slot, and lessthan buffer time
         else if(date("Y-m-d H:i",$now) > date("Y-m-d H:i",$StartTime) && date("Y-m-d H:i",$now) <= date("Y-m-d H:i",strtotime('+'.$Duration.' minutes',$StartTime)) && date("Y-m-d H:i",$now) <= date("Y-m-d H:i",strtotime('+'.$BufferTime.' minutes',$StartTime))){
             
               $ReturnArray[] = array("slotTime"=>date("Y-m-d H:i",$slotTime),"slotDate"=>$dateSelected,"startTime"=>$sTime,"endTime"=>$eTime,"slotType"=>"CURRENT","bufferTime"=>$BufferTime,"sTime"=>date("H:i",$StartTime),"eTime"=>date("H:i",strtotime('+'.$Duration.' minutes',$StartTime)),"maxOrders"=>$maxOrders,"ordersPlaced"=>$bookedOrders);
         }   
        }
        
        
            $StartTime += $AddMins;
    }
    
    
    return $ReturnArray;
}


  public function activeTimeSlot($storeId){
    $db = \Config\Database::connect();
 
     $builder = $db->table('time_slot ps');
    
     $builder->select('ps.*');
     
      if(!empty($storeId)){
        $builder->where('ps.store_id',$storeId);  
    }
    
    $query = $builder->get();
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      return $result[0];
    }
    
    return null;
 }




//  public function timeSlots($storeId){
    
//     $ReturnArray = array();
    
    
//     $storeConfig = $this->config($storeId);
   
   
//   if(!empty($storeConfig)){
//       $today = date("Y-m-d");
//      $tomorrow = date("Y-m-d", strtotime(' +1 day'));
//      $nextTomorrow = date("Y-m-d", strtotime(' +2 day'));
    
   
    
//     $now = strtotime(date("Y-m-d H:i"));
    
    
//     $todaySlots = $this->availableSlots($now,$today,"today");
//     $tomorrowSlots = $this->availableSlots($now,$tomorrow,"selected");
//     $nextTomorrowSlots = $this->availableSlots($now,$nextTomorrow,"selected");
    
//     if(!empty($todaySlots)){
//         $ReturnArray[] = array("slot"=>"Today","date"=>$today,"slots"=>$todaySlots);
//     }
    
//      if(!empty($tomorrowSlots)){
//         $ReturnArray[] = array("slot"=>date("l",strtotime($tomorrow)),"date"=>$tomorrow,"slots"=>$tomorrowSlots);
//     }

//     if(!empty($nextTomorrowSlots)){
//          $ReturnArray[] = array("slot"=>date("l",strtotime($nextTomorrow)),"date"=>$nextTomorrow,"slots"=>$nextTomorrowSlots); //D d M, Y
//     }
    
    
//   }else{
       
//       return null;
//   }
    
    
  
  
//     return $ReturnArray;
// }


// public function availableSlots($now,$dateSelected,$filter){
    
//     $ReturnArray = array();
    
//     $Duration = 120;
//     $Deley = 0;
//     $BufferTime = 60;
//     $maxOrders = 15;
    
    
//     $StartTime    = strtotime ($dateSelected." 07:00");
//     $EndTime      = strtotime ($dateSelected." 18:00"); 

//     $AddMins  = (($Duration * 60)+($Deley * 60));
    
 
    
//   while ($StartTime <= $EndTime) //Run loop
//     {
        
        
//         $sTime = date ("g:i A", $StartTime);
//         $eTime = date('g:i A',strtotime('+'.$Duration.' minutes',$StartTime));
        
//       //  $bookedOrders = $this->getSlotOrdersCount($dateSelected,"15:20");
      
//       $bookedOrders =0;
      
      
      
//       $db = \Config\Database::connect();
      

//       $nextSlotStartTime = strtotime ($dateSelected." ".date("H:i",strtotime('+'.$Duration.' minutes',$StartTime)));
//       $slotTime =strtotime ($dateSelected." ".date("H:i",$now));
      
//       if(strcmp($filter,"today")==0){
//           $slotTime    = strtotime ($dateSelected." ".date("H:i",$now));
//           $query = $db->query("SELECT COUNT(*) as slotOrdersCount FROM user_order WHERE slot_date ='$dateSelected' AND '".date("H:i",$slotTime)."' BETWEEN slot_start_time AND slot_end_time AND slot_end_time >= '".date("H:i",$nextSlotStartTime)."'");
         
//       }else{
//           $slotTime =strtotime ($dateSelected." ".date("H:i",$StartTime));
//           $slotEndTime =strtotime ($dateSelected." ".date("H:i",strtotime('+'.$Duration.' minutes',$StartTime)));
//           $query = $db->query("SELECT COUNT(*) as slotOrdersCount FROM user_order WHERE slot_date ='$dateSelected' AND (slot_start_time<='".date("H:i",$slotTime)."' AND '".date("H:i",$slotEndTime)."' <= slot_end_time)");
         
//       }
      

      
//      // echo date("Y-m-d H:i",$slotTime);
      
//       // COUNT(*) as slotOrdersCount
      
      
//      // $query = $db->query("SELECT slot_start_time,slot_end_time,slot_date FROM user_order WHERE slot_date ='$dateSelected' AND '".date("H:i",$slotTime)."' BETWEEN slot_start_time AND slot_end_time AND slot_end_time >= '".date("H:i",$nextSlotStartTime)."'"); // slot_date ='$dateSelected' AND
//   //  $query = $db->query("SELECT slot_start_time,slot_end_time,slot_date FROM user_order WHERE slot_date ='$dateSelected' AND (slot_start_time<='".date("H:i",$slotTime)."' AND '".date("H:i",$slotTime)."' <= slot_end_time) AND slot_end_time>= '".date("H:i",$nextSlotStartTime)."'");
//   //  echo "\nSELECT slot_start_time,slot_end_time,slot_date FROM user_order WHERE slot_date ='$dateSelected' AND (slot_start_time<='".date("H:i",$slotTime)."' AND '".date("H:i",$slotTime)."' <= slot_end_time) AND slot_end_time>= '".date("H:i",$nextSlotStartTime)."'";
  
//      $result =  $query->getResult();
   
//       if(!empty($result)){
//           $bookedOrders =$result[0]->slotOrdersCount; 
//          //$bookedOrders =$result[0];
//       }
        
        
//         if(date("Y-m-d H:i",$StartTime) > date("Y-m-d H:i",$now)){
//              $ReturnArray[] = array("slotTime"=>date("Y-m-d H:i",$slotTime),"slotDate"=>$dateSelected,"startTime"=>$sTime,"endTime"=>$eTime,"slotType"=>"SCHEDULED","bufferTime"=>$BufferTime,"now"=>date("Y-m-d H:i",$now),"sTime"=>date("H:i",$StartTime),"eTime"=>date("H:i",strtotime('+'.$Duration.' minutes',$StartTime)),"maxOrders"=>$maxOrders,"ordersPlaced"=>$bookedOrders);
             
//          }
//          // between start and end slot, and lessthan buffer time
//          else if(date("Y-m-d H:i",$now) > date("Y-m-d H:i",$StartTime) && date("Y-m-d H:i",$now) <= date("Y-m-d H:i",strtotime('+'.$Duration.' minutes',$StartTime)) && date("Y-m-d H:i",$now) <= date("Y-m-d H:i",strtotime('+'.$BufferTime.' minutes',$StartTime))){
             
//               $ReturnArray[] = array("slotTime"=>date("Y-m-d H:i",$slotTime),"slotDate"=>$dateSelected,"startTime"=>$sTime,"endTime"=>$eTime,"slotType"=>"CURRENT","bufferTime"=>$BufferTime,"sTime"=>date("H:i",$StartTime),"eTime"=>date("H:i",strtotime('+'.$Duration.' minutes',$StartTime)),"maxOrders"=>$maxOrders,"ordersPlaced"=>$bookedOrders);
//          }   
//             $StartTime += $AddMins;
//     }
    
    
//     return $ReturnArray;
// }


//   public function activeList($limit,$offset){
//     $db = \Config\Database::connect();
 
//      $builder = $db->table('time_slot ps');
    
//      $builder->select('ps.*');
//      $builder->where('ps.status','YES');  
    
//     $query = $builder->get();
//     $result = array();
    
//     if($builder->countAll() > 0)
//     {
//       $result = $query->getResult();
//     }
    
//     return $result;
//  }

}
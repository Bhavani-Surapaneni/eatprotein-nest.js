<?php namespace App\Models;

use CodeIgniter\Model;


class OrderItemModel extends Model{
    
  protected $table = 'order_item';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['product_id','price_id','name', 'quantity', 'size', 'measure', 'price', 'c_gst', 's_gst', 'total_tax', 'offer_price', 'item_total','order_id' ,'store_id','app_share','f_share','store_amount'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  

  
}
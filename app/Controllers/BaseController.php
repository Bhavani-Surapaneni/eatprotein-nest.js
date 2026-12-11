<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Class BaseController
 *
 * BaseController provides a convenient place for loading components
 * and performing functions that are needed by all your controllers.
 * Extend this class in any new controllers:
 *     class Home extends BaseController
 *
 * For security be sure to declare any new methods as protected or private.
 */

class BaseController extends Controller
{
    
    
    const REQ_API_KEY ="A31AB78E-C4C7-4C9E-AD98-6D6A1B801E45";
    
    const HTTP_CONTINUE = 100;
    const HTTP_SWITCHING_PROTOCOLS = 101;
    const HTTP_PROCESSING = 102;            // RFC2518

    // Success

    /**
     * The request has succeeded
     */
    const HTTP_OK = 200;

    /**
     * The server successfully created a new resource
     */
    const HTTP_CREATED = 201;
    const HTTP_ACCEPTED = 202;
    const HTTP_NON_AUTHORITATIVE_INFORMATION = 203;

    /**
     * The server successfully processed the request, though no content is returned
     */
    const HTTP_NO_CONTENT = 204;
    const HTTP_RESET_CONTENT = 205;
    const HTTP_PARTIAL_CONTENT = 206;
    const HTTP_MULTI_STATUS = 207;          // RFC4918
    const HTTP_ALREADY_REPORTED = 208;      // RFC5842
    const HTTP_IM_USED = 226;               // RFC3229

    // Redirection

    const HTTP_MULTIPLE_CHOICES = 300;
    const HTTP_MOVED_PERMANENTLY = 301;
    const HTTP_FOUND = 302;
    const HTTP_SEE_OTHER = 303;

    /**
     * The resource has not been modified since the last request
     */
    const HTTP_NOT_MODIFIED = 304;
    const HTTP_USE_PROXY = 305;
    const HTTP_RESERVED = 306;
    const HTTP_TEMPORARY_REDIRECT = 307;
    const HTTP_PERMANENTLY_REDIRECT = 308;  // RFC7238

    // Client Error

    /**
     * The request cannot be fulfilled due to multiple errors
     */
    const HTTP_BAD_REQUEST = 400;

    /**
     * The user is unauthorized to access the requested resource
     */
    const HTTP_UNAUTHORIZED = 401;
    const HTTP_PAYMENT_REQUIRED = 402;

    /**
     * The requested resource is unavailable at this present time
     */
    const HTTP_FORBIDDEN = 403;

    /**
     * The requested resource could not be found
     *
     * Note: This is sometimes used to mask if there was an UNAUTHORIZED (401) or
     * FORBIDDEN (403) error, for security reasons
     */
    const HTTP_NOT_FOUND = 404;

    /**
     * The request method is not supported by the following resource
     */
    const HTTP_METHOD_NOT_ALLOWED = 405;

    /**
     * The request was not acceptable
     */
    const HTTP_NOT_ACCEPTABLE = 406;
    const HTTP_PROXY_AUTHENTICATION_REQUIRED = 407;
    const HTTP_REQUEST_TIMEOUT = 408;

    /**
     * The request could not be completed due to a conflict with the current state
     * of the resource
     */
    const HTTP_CONFLICT = 409;
    const HTTP_GONE = 410;
    const HTTP_LENGTH_REQUIRED = 411;
    const HTTP_PRECONDITION_FAILED = 412;
    const HTTP_REQUEST_ENTITY_TOO_LARGE = 413;
    const HTTP_REQUEST_URI_TOO_LONG = 414;
    const HTTP_UNSUPPORTED_MEDIA_TYPE = 415;
    const HTTP_REQUESTED_RANGE_NOT_SATISFIABLE = 416;
    const HTTP_EXPECTATION_FAILED = 417;
    const HTTP_I_AM_A_TEAPOT = 418;                                               // RFC2324
    const HTTP_UNPROCESSABLE_ENTITY = 422;                                        // RFC4918
    const HTTP_LOCKED = 423;                                                      // RFC4918
    const HTTP_FAILED_DEPENDENCY = 424;                                           // RFC4918
    const HTTP_RESERVED_FOR_WEBDAV_ADVANCED_COLLECTIONS_EXPIRED_PROPOSAL = 425;   // RFC2817
    const HTTP_UPGRADE_REQUIRED = 426;                                            // RFC2817
    const HTTP_PRECONDITION_REQUIRED = 428;                                       // RFC6585
    const HTTP_TOO_MANY_REQUESTS = 429;                                           // RFC6585
    const HTTP_REQUEST_HEADER_FIELDS_TOO_LARGE = 431;                             // RFC6585

    // Server Error

    /**
     * The server encountered an unexpected error
     *
     * Note: This is a generic error message when no specific message
     * is suitable
     */
    const HTTP_INTERNAL_SERVER_ERROR = 500;

    /**
     * The server does not recognise the request method
     */
    const HTTP_NOT_IMPLEMENTED = 501;
    const HTTP_BAD_GATEWAY = 502;
    const HTTP_SERVICE_UNAVAILABLE = 503;
    const HTTP_GATEWAY_TIMEOUT = 504;
    const HTTP_VERSION_NOT_SUPPORTED = 505;
    const HTTP_VARIANT_ALSO_NEGOTIATES_EXPERIMENTAL = 506;                        // RFC2295
    const HTTP_INSUFFICIENT_STORAGE = 507;                                        // RFC4918
    const HTTP_LOOP_DETECTED = 508;                                               // RFC5842
    const HTTP_NOT_EXTENDED = 510;                                                // RFC2774
    const HTTP_NETWORK_AUTHENTICATION_REQUIRED = 511;
    
        protected $http_status_codes = [
        self::HTTP_OK => 'OK',
        self::HTTP_CREATED => 'CREATED',
        self::HTTP_NO_CONTENT => 'NO CONTENT',
        self::HTTP_NOT_MODIFIED => 'NOT MODIFIED',
        self::HTTP_BAD_REQUEST => 'BAD REQUEST',
        self::HTTP_UNAUTHORIZED => 'UNAUTHORIZED',
        self::HTTP_FORBIDDEN => 'FORBIDDEN',
        self::HTTP_NOT_FOUND => 'NOT FOUND',
        self::HTTP_METHOD_NOT_ALLOWED => 'METHOD NOT ALLOWED',
        self::HTTP_NOT_ACCEPTABLE => 'NOT ACCEPTABLE',
        self::HTTP_CONFLICT => 'CONFLICT',
        self::HTTP_INTERNAL_SERVER_ERROR => 'INTERNAL SERVER ERROR',
        self::HTTP_NOT_IMPLEMENTED => 'NOT IMPLEMENTED'
    ];
    
    const STATUS_SUCCESS = true;
   const STATUS_FAILURE = false;
    
    const API_KEY_MISSING = "Unauthorized Request";
    const API_KEY_MISMATCH = "INVALID API KEY";
    
    
    const ERROR_FORM_FIELDS_REQUIRED = "Required fields are missing";
    const RECORD_CREATED_UPDATED_SUCCESS = "Record Created / Updated Successfully";
    const RECORD_RETRIVED_SUCCESS = "Records Retrieved Successfully";
    const RECORD_DELETED_SUCCESS = "Record Deleted Successfully";
    const USER_LOGIN_SUCCESS = "Login Success";
    
    const NO_RECORDS ="Sorry!! No data found.";
    
    
    
    const REQ_POST ="post";
    const REQ_PUT ="put";
    const REQ_GET ="get";
    const REQ_DELETE ="delete";
    
    
	/**
	 * Instance of the main Request object.
	 *
	 * @var IncomingRequest|CLIRequest
	 */
	protected $request;

	/**
	 * An array of helpers to be loaded automatically upon
	 * class instantiation. These helpers will be available
	 * to all other controllers that extend BaseController.
	 *
	 * @var array
	 */
	protected $helpers = [];

	/**
	 * Constructor.
	 *
	 * @param RequestInterface  $request
	 * @param ResponseInterface $response
	 * @param LoggerInterface   $logger
	 */
	public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
	{
		// Do Not Edit This Line
		parent::initController($request, $response, $logger);
		
		
		// Single source of truth for CORS headers on every request.
		// Do NOT also set these in publisResult / publisResultData /
		// publishResultDownload below — that caused duplicate header values.
		header("Access-Control-Allow-Origin: *");
        // Browsers never let "*" cover Authorization, so it is named (nutrition admin routes send a Bearer token).
        header("Access-Control-Allow-Headers: *, Authorization"); //X-API-KEY, Origin, X-Requested-With, Content-Type, Accept, Access-Control-Request-Method
        header("Access-Control-Allow-Methods: GET, POST, OPTIONS, PUT, PATCH, DELETE");
        header("Content-Type: application/json");
       
         $method = $_SERVER['REQUEST_METHOD'];
        if($method == "OPTIONS") {
            die();
        }
		
	    if (!($request->hasHeader('api-access-key'))){
                $this->publisResult(self::STATUS_FAILURE,null,self:: API_KEY_MISSING ,self::HTTP_FORBIDDEN,self::HTTP_FORBIDDEN);
                 die();
          
        }
        
      // getHeaderLine to get value of Header.
         if (($request->hasHeader('api-access-key') && strcmp($request->getHeaderLine('api-access-key'), self:: REQ_API_KEY) !== 0)){
                $this->publisResult(self::STATUS_FAILURE,null,self:: API_KEY_MISMATCH ,self::HTTP_UNAUTHORIZED,self::HTTP_UNAUTHORIZED);
                 die();

        }

        // Coordinates are written straight into the distance SQL, so anything but a number is refused here.
        foreach (['latitude', 'longitude', 'lat', 'lng'] as $coordinate) {
            $value = $request->getGet($coordinate) ?? $request->getPost($coordinate);
            if ($value !== null && $value !== '' && !is_numeric($value)) {
                $this->publisResult(self::STATUS_FAILURE,null,"$coordinate must be a number",self::HTTP_BAD_REQUEST,self::HTTP_BAD_REQUEST);
                die();
            }
        }

        $this->guardUserId($request);


		//--------------------------------------------------------------------
		// Preload any models, libraries, etc, here.
		//--------------------------------------------------------------------
		// E.g.: $this->session = \Config\Services::session();
	}
	
	
	/**
	 * The shop endpoints (/Cart, /Order, /UserAddress, /Wishlist, ...) act for the
	 * `userId` the client sends. When a customer sends their Bearer token
	 * (nutrition/auth/firebase), every userId in the request must be theirs:
	 * one customer can no longer read or change another customer's cart,
	 * orders or addresses. Staff tokens may act for any user.
	 *
	 * Old app builds send no token and keep working, unless
	 * nutrition.requireUserToken is turned on; then a request with a userId
	 * needs a valid token.
	 */
	private function guardUserId(RequestInterface $request): void
	{
		$ids = [];
		foreach (['userId', 'user_id'] as $key) {
			foreach ([$request->getGet($key), $request->getPost($key)] as $v) {
				if ($v !== null && $v !== '') $ids[] = (string) $v;
			}
		}
		$json = json_decode((string) $request->getBody(), true);
		if (is_array($json)) {
			foreach (['userId', 'user_id'] as $key) {
				if (isset($json[$key]) && is_scalar($json[$key]) && (string) $json[$key] !== '') $ids[] = (string) $json[$key];
			}
		}
		if (!$ids) return;

		$requireToken = (bool) config('Nutrition')->requireUserToken;
		$header = trim($request->getHeaderLine('Authorization'));
		$user = null;
		if ($header !== '') {
			try {
				$user = \App\Libraries\Nutrition\Auth::user($header);
			} catch (\Throwable $e) {
				// An old client may send a stale token; without enforcement it counts as no token.
				if ($requireToken) {
					$this->publisResult(self::STATUS_FAILURE, null, 'Your session has expired. Sign in again.', self::HTTP_UNAUTHORIZED, self::HTTP_UNAUTHORIZED);
					die();
				}
			}
		}
		if ($user === null) {
			if ($requireToken) {
				$this->publisResult(self::STATUS_FAILURE, null, 'Sign in to continue.', self::HTTP_UNAUTHORIZED, self::HTTP_UNAUTHORIZED);
				die();
			}
			return;
		}
		// Staff (admin panel, store owners, delivery) act for customers.
		if (($user['role'] ?? null) !== 'USER') return;
		foreach ($ids as $id) {
			if ($id !== (string) $user['sub']) {
				$this->publisResult(self::STATUS_FAILURE, null, 'This request is for another user.', self::HTTP_FORBIDDEN, self::HTTP_FORBIDDEN);
				die();
			}
		}
	}

	public function publisResult($status,$resultData,$message,$responseCode,$statusCode){
	     $response = service('response');
	      $data =[
                        'status' => $status,
                        'statusCode' => $statusCode,
                        'responseCode' => $responseCode,
                        'result' => $resultData,
                        'message' => $message,
                    ];
                    
	     // CORS headers already set once in initController() above — do not repeat here.
	     $response->setStatusCode($responseCode)
              ->setJSON($data)->send();
	}
	
	public function publisResultData($status,$resultData,$message,$responseCode,$statusCode,$errors){
	     $response = service('response');
	      $data =[
                        'status' => $status,
                        'statusCode' => $statusCode,
                        'responseCode' => $responseCode,
                        'result' => $errors,
                        'message' => $message
                    ];
                    
	     // CORS headers already set once in initController() above — do not repeat here.
	     $response->setStatusCode($responseCode)
              ->setJSON($data)->send();
	}
	
		public function publishResultDownload($status,$resultData,$message,$responseCode,$statusCode){
	     $response = service('response');
	   //   $data =[
    //                     'status' => $status,
    //                     'statusCode' => $statusCode,
    //                     'responseCode' => $responseCode,
    //                     'result' => $resultData,
    //                     'message' => $message,
    //                 ];
                    
	     // CORS headers already set once in initController() above — do not repeat here.
	     $response->setStatusCode($responseCode)
              ->setJSON($resultData)->send();
	}
	
	
    public function validateRequest($input, $rule){
        
       $validation =  \Config\Services::validation();
       $validation->run($input, $rule);
       $errors = $validation->getErrors();
       
       return  $errors;
    }
    
     public function checkRequestMethod($requiredMethod){
    
    if($this->request->getMethod() !== $requiredMethod){
    	$this->publisResult(false,null,'Method not allowed. Try to send '.$requiredMethod.' Request',BaseController::HTTP_METHOD_NOT_ALLOWED,BaseController::HTTP_METHOD_NOT_ALLOWED); 
    	die();
    }
    
    $record = $this->getAccessToken();
    
    //echo $record['expires_in'];
    $time = time();
    
    if(empty($record) || $time <= ($record['expires_in']-120)){
         $this->refreshFirebaseAuthToken();
    }
        return true;
    }
    
     public function publisResultList($status,$resultData,$message,$responseCode,$statusCode,$itemCount){
	     $response = service('response');
	      $data =[
                        'status' => $status,
                        'statusCode' => $statusCode,
                        'itemCount' =>$itemCount,
                        'responseCode' => $responseCode,
                        'result' => $resultData,
                        'message' => $message,
                    ];
                    
            
	     $response->setStatusCode($responseCode)
              ->setJSON($data)->send();
	}
	
	public 	function base64UrlEncode($text){
    
    return str_replace(['+', '/', '='],['-', '_', ''],base64_encode($text));
}
	
	public function refreshFirebaseAuthToken(){

            $googleAuthConfigPath =base_url().'/api/writable/fcm/eatprotein-1d655-9d970f91e967.json';
    
            // Read service account details
            $authConfigString = file_get_contents($googleAuthConfigPath);
            
            // Parse service account details
            $authConfig = json_decode($authConfigString);
            
            // Read private key from service account details
            $secret = openssl_get_privatekey($authConfig->private_key);
            
            // Create the token header
            $header = json_encode([
                'typ' => 'JWT',
                'alg' => 'RS256'
            ]);
            
            // Get seconds since 1 January 1970
            $time = time();
            
            // Allow 1 minute time deviation
            $start = $time - 60;
            $end = $time + 3600;
            
            
            $payload = json_encode([
                "iss" => $authConfig->client_email,
                "scope" => "https://www.googleapis.com/auth/firebase.messaging",
                "aud" => "https://oauth2.googleapis.com/token",
                "exp" => $end,
                "iat" => $start
            ]);
            
            // Encode Header
            $base64UrlHeader = $this->base64UrlEncode($header);
            
            // Encode Payload
            $base64UrlPayload = $this->base64UrlEncode($payload);
            
            // Create Signature Hash
            $result = openssl_sign($base64UrlHeader . "." . $base64UrlPayload, $signature, $secret, OPENSSL_ALGO_SHA256);
            
            // Encode Signature to Base64Url String
            $base64UrlSignature = $this->base64UrlEncode($signature);
            
            // Create JWT
            $jwt = $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
            
            //-----Request token------
            $options = array('http' => array(
                'method'  => 'POST',
                'content' => 'grant_type=urn:ietf:params:oauth:grant-type:jwt-bearer&assertion='.$jwt,
                'header'  => "Content-Type: application/x-www-form-urlencoded"
            ));
            $context  = stream_context_create($options);
            $responseText = file_get_contents("https://oauth2.googleapis.com/token", false, $context);
            
            $response = json_decode($responseText);
            
            $data = array();
            $data['token'] = $response->access_token;
            $data['expires_in'] = $end;
            
            $requestModel = model('App\Models\FcmTokenModel');
            $record = $this->getAccessToken();
    
            if(!empty($record)){
               $requestModel->update($record['id'],$data); 
            }else{
                $insert_id = $requestModel->insert($data);
            }
            
            //  return $this->publisResult(true,array("response"=>$response,"record"=>$this->getAccessToken(),"start"=>$start,"end"=>$end),'Records Retrived Successfully',BaseController::HTTP_OK,BaseController::HTTP_OK); 
  
	}
	
	public function getAccessToken(){
	    $requestModel = model('App\Models\FcmTokenModel');
	    $record = $requestModel->first();
	    return $record;
	    
	}
	
	public function getAuthToken(){
	    $requestModel = model('App\Models\FcmTokenModel');
	    $record = $requestModel->first();
	    
	    if(!empty($record)){
	     return $record['token'];
	    }else{
	        return "";
	    }
	    
	}
	
// 	public function getAccessTokenExpTime(){
// 	    $requestModel = model('App\Models\FcmTokenModel');
// 	    $record = $requestModel->first();
// 	    return $record;
	    
// 	}
	
}
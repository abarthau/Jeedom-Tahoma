<?php
/* This file is part of the "Somfy TaHoma" plugin for Jeedom.
 * Distributed under the GNU General Public License v3 or later. See LICENSE.
 */

/**
 * Erreur renvoyée par l'API Somfy / Overkiz.
 */
class somfytahomaException extends Exception {
  const AUTH = 'auth';               // identifiants ou token refusés : inutile de réessayer
  const SESSION = 'session';         // jeton de session expiré : se reconnecter
  const RATE = 'rate';               // trop de requêtes : attendre
  const LISTENER = 'listener';       // abonnement aux événements expiré : se réabonner
  const QUEUE = 'queue';             // trop d'exécutions simultanées sur la box
  const UNAVAILABLE = 'unavailable'; // réseau, maintenance ou box injoignable
  const API = 'api';                 // toute autre erreur renvoyée par l'API

  private $kind;

  public function __construct($_message, $_kind = self::API) {
    parent::__construct($_message);
    $this->kind = $_kind;
  }

  public function getKind() {
    return $this->kind;
  }
}

/**
 * Client HTTP de l'API Overkiz utilisée par les box Somfy.
 *
 * Deux modes, même format de données :
 *  - cloud : serveurs Somfy, compte de l'application TaHoma (seul mode possible avec le Connectivity Kit)
 *  - local : API locale de la box (« mode développeur »), token
 *
 * Cette classe ne dépend pas de Jeedom, ce qui permet de la tester seule.
 */
class somfytahomaClient {
  const MODE_CLOUD = 'cloud';
  const MODE_LOCAL = 'local';

  const CLOUD_URL = 'https://ha101-1.overkiz.com/enduser-mobile-web/enduserAPI';
  const AUTH_URL = 'https://accounts.somfy.com/oauth/oauth/v2/token/jwt';
  // Identifiants publics de l'application TaHoma, utilisés aussi par Home Assistant (pyoverkiz).
  // Ce ne sont pas des secrets propres à l'utilisateur.
  const CLIENT_ID = '0d8e920c-1478-11e7-a377-02dd59bd3041_1ewvaqmclfogo4kcsoo0c8k4kso884owg08sg8c40sk4go4ksg';
  const CLIENT_SECRET = '12k73w1n540g8o4cokg0cw84cog840k84cwggscwg884004kgk';

  private $options;

  /**
   * @param array $_options
   *  mode, username, password, host, port, pin, token, verifySsl, caFile
   *  load : function(): array      lit la session enregistrée
   *  save : function(array): void  enregistre la session
   *  lock : function(callable)     exécute la fonction en exclusion mutuelle
   *  cloudUrl, authUrl, localUrl   adresses de remplacement (tests)
   */
  public function __construct(array $_options) {
    $memory = array();
    $this->options = array_merge(array(
      'mode' => self::MODE_CLOUD,
      'username' => '',
      'password' => '',
      'host' => '',
      'port' => 8443,
      'pin' => '',
      'token' => '',
      'verifySsl' => true,
      'caFile' => '',
      'timeout' => 15,
      'cloudUrl' => self::CLOUD_URL,
      'authUrl' => self::AUTH_URL,
      'localUrl' => '',
      'load' => function () use (&$memory) {
        return $memory;
      },
      'save' => function ($_session) use (&$memory) {
        $memory = $_session;
      },
      'lock' => function ($_callback) {
        return $_callback();
      },
    ), $_options);
  }

  public function isLocal() {
    return $this->options['mode'] == self::MODE_LOCAL;
  }

  /* ---------------------------- Méthodes de l'API ---------------------------- */

  public function getSetup() {
    return $this->request('GET', '/setup');
  }

  public function getDevices() {
    return $this->request('GET', '/setup/devices');
  }

  public function getStates($_deviceUrl) {
    return $this->request('GET', '/setup/devices/' . rawurlencode($_deviceUrl) . '/states');
  }

  public function registerListener() {
    $result = $this->request('POST', '/events/register');
    if (empty($result['id'])) {
      throw new somfytahomaException('Abonnement aux événements refusé : réponse inattendue');
    }
    return $result['id'];
  }

  public function fetchEvents($_listenerId) {
    return $this->request('POST', '/events/' . rawurlencode($_listenerId) . '/fetch');
  }

  /**
   * Envoie en un seul ordre les commandes d'un ou plusieurs équipements.
   * @param array $_commands deviceURL => array('name' => ..., 'parameters' => array(...))
   * @return string identifiant d'exécution
   */
  public function execute(array $_commands, $_label = 'Jeedom') {
    $actions = array();
    foreach ($_commands as $url => $command) {
      $actions[] = array('deviceURL' => $url, 'commands' => array($command));
    }
    $result = $this->request('POST', '/exec/apply', array(
      'label' => $_label,
      'actions' => $actions,
    ));
    if (empty($result['execId'])) {
      throw new somfytahomaException('Commande refusée : réponse inattendue');
    }
    return $result['execId'];
  }

  /* ------------------------------ Requêtes HTTP ------------------------------ */

  private function request($_method, $_path, $_body = null) {
    try {
      return $this->send($_method, $_path, $_body);
    } catch (somfytahomaException $e) {
      if ($this->isLocal() || $e->getKind() != somfytahomaException::SESSION) {
        throw $e;
      }
    }
    // La requête a été refusée avant d'être traitée : on peut la rejouer avec un nouveau jeton.
    $this->forgetAccessToken();
    try {
      return $this->send($_method, $_path, $_body);
    } catch (somfytahomaException $e) {
      if ($e->getKind() == somfytahomaException::SESSION) {
        throw new somfytahomaException($e->getMessage(), somfytahomaException::AUTH);
      }
      throw $e;
    }
  }

  private function send($_method, $_path, $_body) {
    $curl = array();
    if ($this->isLocal()) {
      $url = $this->localBaseUrl($curl);
      $bearer = $this->options['token'];
      if ($bearer == '') {
        throw new somfytahomaException('Token local non renseigné', somfytahomaException::AUTH);
      }
    } else {
      $url = $this->options['cloudUrl'];
      $bearer = $this->accessToken();
    }
    $headers = array('Accept: application/json', 'Authorization: Bearer ' . $bearer);
    $payload = '';
    if ($_body !== null) {
      $headers[] = 'Content-Type: application/json';
      $payload = json_encode($_body);
    }
    list($code, $raw) = $this->http($_method, $url . $_path, $headers, $payload, $curl);
    if ($code >= 200 && $code < 300) {
      if (trim($raw) === '') {
        return array();
      }
      $data = json_decode($raw, true);
      if (!is_array($data)) {
        throw new somfytahomaException('Réponse illisible de l\'API', somfytahomaException::UNAVAILABLE);
      }
      return $data;
    }
    throw $this->buildError($code, $raw);
  }

  /**
   * La box présente un certificat au nom de gateway-<PIN>.local, signé par l'autorité Overkiz.
   * Avec le PIN, on vérifie donc le certificat tout en se connectant par l'adresse IP.
   */
  private function localBaseUrl(array &$_curl) {
    if ($this->options['localUrl'] != '') {
      return $this->options['localUrl'];
    }
    $host = $this->options['host'];
    $port = (int) $this->options['port'];
    if ($host == '') {
      throw new somfytahomaException('Adresse IP de la box non renseignée', somfytahomaException::AUTH);
    }
    if ($this->options['verifySsl']) {
      if ($this->options['pin'] == '') {
        throw new somfytahomaException('Le code PIN de la box est nécessaire pour vérifier son certificat', somfytahomaException::AUTH);
      }
      $name = 'gateway-' . $this->options['pin'] . '.local';
      $_curl[CURLOPT_CAINFO] = $this->options['caFile'];
      $_curl[CURLOPT_CONNECT_TO] = array($name . ':' . $port . ':' . $host . ':' . $port);
      $host = $name;
    } else {
      $_curl[CURLOPT_SSL_VERIFYPEER] = false;
      $_curl[CURLOPT_SSL_VERIFYHOST] = 0;
    }
    return 'https://' . $host . ':' . $port . '/enduser-mobile-web/1/enduserAPI';
  }

  private function http($_method, $_url, array $_headers, $_payload, array $_curl = array()) {
    $ch = curl_init($_url);
    curl_setopt_array($ch, $_curl + array(
      CURLOPT_CUSTOMREQUEST => $_method,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => $_headers,
      CURLOPT_CONNECTTIMEOUT => 8,
      CURLOPT_TIMEOUT => $this->options['timeout'],
      CURLOPT_USERAGENT => 'Jeedom-somfytahoma',
    ));
    if ($_method != 'GET') {
      curl_setopt($ch, CURLOPT_POSTFIELDS, $_payload);
    }
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($raw === false) {
      throw new somfytahomaException('Connexion impossible : ' . $error, somfytahomaException::UNAVAILABLE);
    }
    return array($code, $raw);
  }

  private function buildError($_code, $_raw) {
    $data = json_decode($_raw, true);
    $errorCode = isset($data['errorCode']) && is_string($data['errorCode']) ? $data['errorCode'] : '';
    $message = isset($data['error']) && is_string($data['error']) ? $data['error'] : '';
    $text = $errorCode . ' ' . $message;
    $rules = array(
      somfytahomaException::RATE => array('QUOTA_EXCEEDED', 'Too many requests', 'Too many attempts', 'too many concurrent requests'),
      somfytahomaException::QUEUE => array('EXEC_QUEUE_FULL', 'Too many executions', 'Execution queue is full'),
      somfytahomaException::LISTENER => array('Invalid event listener', 'No registered event listener'),
      somfytahomaException::AUTH => array('Bad credentials', 'No such user account'),
      somfytahomaException::SESSION => array('Not authenticated', 'Missing authorization token', 'Invalid token'),
    );
    $kind = null;
    foreach ($rules as $candidate => $needles) {
      foreach ($needles as $needle) {
        if (stripos($text, $needle) !== false) {
          $kind = $candidate;
          break 2;
        }
      }
    }
    if ($kind === null) {
      if ($_code == 429) {
        $kind = somfytahomaException::RATE;
      } elseif ($_code == 401) {
        $kind = somfytahomaException::SESSION;
      } elseif ($_code >= 500) {
        $kind = somfytahomaException::UNAVAILABLE;
      } else {
        $kind = somfytahomaException::API;
      }
    }
    if ($this->isLocal() && $kind == somfytahomaException::SESSION) {
      $kind = somfytahomaException::AUTH;
    }
    return new somfytahomaException('Erreur ' . $_code . ($message != '' ? ' : ' . $message : ''), $kind);
  }

  /* ------------------------------ Session cloud ------------------------------ */

  private function accessToken() {
    $session = call_user_func($this->options['load']);
    if ($this->isUsable($session)) {
      return $session['access_token'];
    }
    // Le démon et les commandes partagent la session : une seule connexion à la fois.
    $self = $this;
    return call_user_func($this->options['lock'], function () use ($self) {
      return $self->renewSession();
    });
  }

  /** Réservé à accessToken() ; publique uniquement pour l'appel depuis la fermeture. */
  public function renewSession() {
    $session = call_user_func($this->options['load']);
    if ($this->isUsable($session)) {
      return $session['access_token'];
    }
    $token = null;
    if (!empty($session['refresh_token'])) {
      try {
        $token = $this->askToken(array('grant_type' => 'refresh_token', 'refresh_token' => $session['refresh_token']));
      } catch (somfytahomaException $e) {
        if ($e->getKind() != somfytahomaException::AUTH) {
          throw $e;
        }
      }
    }
    if ($token === null) {
      if ($this->options['username'] == '' || $this->options['password'] == '') {
        throw new somfytahomaException('Identifiants Somfy non renseignés', somfytahomaException::AUTH);
      }
      $token = $this->askToken(array(
        'grant_type' => 'password',
        'username' => $this->options['username'],
        'password' => $this->options['password'],
      ));
    }
    $lifetime = isset($token['expires_in']) ? (int) $token['expires_in'] : 300;
    call_user_func($this->options['save'], array(
      'access_token' => $token['access_token'],
      'refresh_token' => isset($token['refresh_token']) ? $token['refresh_token'] : '',
      'expires_at' => time() + max(30, $lifetime - 60),
    ));
    return $token['access_token'];
  }

  private function isUsable($_session) {
    return is_array($_session) && !empty($_session['access_token']) && !empty($_session['expires_at']) && $_session['expires_at'] > time();
  }

  private function forgetAccessToken() {
    $session = call_user_func($this->options['load']);
    if (is_array($session) && $session) {
      $session['access_token'] = '';
      call_user_func($this->options['save'], $session);
    }
  }

  private function askToken(array $_fields) {
    $_fields += array('client_id' => self::CLIENT_ID, 'client_secret' => self::CLIENT_SECRET);
    list($code, $raw) = $this->http(
      'POST',
      $this->options['authUrl'],
      array('Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'),
      http_build_query($_fields)
    );
    $data = json_decode($raw, true);
    if ($code >= 200 && $code < 300 && !empty($data['access_token'])) {
      return $data;
    }
    $message = isset($data['message']) && is_string($data['message']) ? $data['message'] : '';
    if ($message == 'error.invalid.grant' || (isset($data['error']) && $data['error'] == 'invalid_grant')) {
      throw new somfytahomaException('Identifiants Somfy refusés', somfytahomaException::AUTH);
    }
    if ($code == 429) {
      throw new somfytahomaException('Trop de tentatives de connexion à Somfy', somfytahomaException::RATE);
    }
    throw new somfytahomaException('Connexion au compte Somfy impossible (code ' . $code . ')', somfytahomaException::UNAVAILABLE);
  }
}

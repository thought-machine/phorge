<?php

final class PhabricatorOAuthServerScopeTestCase
  extends PhutilTestCase {

  public function testFilterScope() {
    $read = PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_READ;
    $write = PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_WRITE;

    $requested = array_fuse(array($read, $write, 'whoami', 'offline_access'));
    $this->assertEqual(
      array_fuse(array($read, $write)),
      PhabricatorOAuthServerScope::filterScope($requested));
  }

  public function testEveryScopeIsDescribed() {
    foreach (PhabricatorOAuthServerScope::getScopeMap() as $key => $spec) {
      $this->assertTrue(
        phutil_nonempty_string(idx($spec, 'name')),
        pht('Scope "%s" has a name.', $key));
      $this->assertTrue(
        phutil_nonempty_string(idx($spec, 'description')),
        pht('Scope "%s" has a description.', $key));
    }
  }

  /**
   * This is the complete list of Conduit methods OAuth clients can call. If
   * you change which methods are available, update it.
   */
  public function testMethodsAvailableToOAuth() {
    $d_read = PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_READ;
    $d_write = PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_WRITE;
    $h_read = PhabricatorOAuthServerScope::SCOPE_HARBORMASTER_READ;
    $always = ConduitAPIMethod::SCOPE_ALWAYS;
    $per_object = ConduitAPIMethod::SCOPE_PER_OBJECT;

    $expect = array(
      'auth.logout' => $always,
      'conduit.getcapabilities' => $always,
      'conduit.query' => $always,
      'maniphest.priority.search' => $always,
      'maniphest.status.search' => $always,
      'user.whoami' => $always,

      'differential.changeset.search' => $d_read,
      'differential.diff.search' => $d_read,
      'differential.getrawdiff' => $d_read,
      'differential.query' => $d_read,
      'differential.querydiffs' => $d_read,
      'differential.revision.search' => $d_read,

      'differential.createcomment' => $d_write,
      'differential.createinline' => $d_write,
      'differential.revision.edit' => $d_write,

      'harbormaster.build.search' => $h_read,
      'harbormaster.buildable.search' => $h_read,
      'harbormaster.target.search' => $h_read,

      'transaction.search' => $per_object,
    );
    ksort($expect);

    $actual = array();
    foreach (ConduitAPIMethod::loadAllConduitMethods() as $name => $method) {
      $scope = $method->getRequiredScope();
      if ($scope !== ConduitAPIMethod::SCOPE_NEVER) {
        $actual[$name] = $scope;
      }
    }
    ksort($actual);

    $this->assertEqual($expect, $actual);
  }

  /**
   * This is the complete list of object types OAuth clients can read through
   * methods which work on any type of object.
   */
  public function testObjectTypesReadableByOAuth() {
    $expect = array(
      DifferentialRevisionPHIDType::TYPECONST =>
        PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_READ,
    );

    $actual = array();
    foreach (PhabricatorPHIDType::getAllTypes() as $type => $type_impl) {
      $scope = $type_impl->getOAuthReadScope();
      if ($scope !== ConduitAPIMethod::SCOPE_NEVER) {
        $actual[$type] = $scope;
      }
    }

    $this->assertEqual($expect, $actual);
  }

  public function testEveryScopeIsUsedAndDefined() {
    $defined = PhabricatorOAuthServerScope::getScopeMap();
    $special = array(
      ConduitAPIMethod::SCOPE_ALWAYS => true,
      ConduitAPIMethod::SCOPE_NEVER => true,
      ConduitAPIMethod::SCOPE_PER_OBJECT => true,
    );

    $used = array();
    foreach (ConduitAPIMethod::loadAllConduitMethods() as $method) {
      $used[$method->getRequiredScope()] = true;
    }
    foreach (PhabricatorPHIDType::getAllTypes() as $type_impl) {
      $used[$type_impl->getOAuthReadScope()] = true;
    }
    $used = array_diff_key($used, $special);

    $this->assertEqual(
      array(),
      array_keys(array_diff_key($used, $defined)),
      pht('Scopes used by methods or object types are defined.'));
    $this->assertEqual(
      array(),
      array_keys(array_diff_key($defined, $used)),
      pht('Defined scopes are used by a method or object type.'));
  }

  public function testTransactionSearchUsesObjectReadScope() {
    $drev = 'PHID-DREV-abcdefghijklmnopqrst';
    $task = 'PHID-TASK-abcdefghijklmnopqrst';

    $allowed = array(
      array('objectIdentifier' => 'D123'),
      array('objectIdentifier' => 'd123'),
      array('objectIdentifier' => $drev),
      array('objectType' => 'DREV'),
    );

    $denied = array(
      array(),
      array('objectIdentifier' => 'T123'),
      array('objectIdentifier' => $task),
      array('objectIdentifier' => 'PHID-'),
      array('objectIdentifier' => 'PHID-DREV'),
      array('objectIdentifier' => 'D0'),
      array('objectIdentifier' => 'D12x'),
      array('objectIdentifier' => ''),
      array('objectIdentifier' => 123),
      array('objectIdentifier' => array('D1')),
      array('objectType' => 'TASK'),
      array('objectType' => 'XXXX'),
      array('objectType' => ''),
      array('objectType' => array('DREV')),
      array('objectType' => 'DREV', 'objectIdentifier' => 'D1'),
      array('objectType' => 'TASK', 'objectIdentifier' => 'D1'),
    );

    $this->assertScopes(
      new TransactionSearchConduitAPIMethod(),
      PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_READ,
      $allowed,
      $denied);
  }

  public function testEditMethodsCanNotCreateObjects() {
    $allowed = array(
      array('objectIdentifier' => 'D123'),
      array('objectIdentifier' => 123),
      array('objectIdentifier' => 'PHID-DREV-abcdefghijklmnopqrst'),
    );

    $denied = array(
      array(),
      array('objectIdentifier' => ''),
      array('objectIdentifier' => 0),
      array('objectIdentifier' => null),
      array('objectIdentifier' => array('D1')),
      array('objectIdentifier' => true),
    );

    $this->assertScopes(
      new DifferentialRevisionEditConduitAPIMethod(),
      PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_WRITE,
      $allowed,
      $denied);
  }

  public function testOtherMethodsAreUnaffectedByParameters() {
    $method = new DifferentialRevisionSearchConduitAPIMethod();
    $this->assertEqual(
      PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_READ,
      $method->getRequiredScopeForRequest($this->newRequest(array())));

    $method = new UserWhoAmIConduitAPIMethod();
    $this->assertEqual(
      ConduitAPIMethod::SCOPE_ALWAYS,
      $method->getRequiredScopeForRequest($this->newRequest(array())));

    $method = new ManiphestEditConduitAPIMethod();
    $this->assertEqual(
      ConduitAPIMethod::SCOPE_NEVER,
      $method->getRequiredScopeForRequest(
        $this->newRequest(array('objectIdentifier' => 'T1'))));
  }

  private function assertScopes(
    ConduitAPIMethod $method,
    $scope,
    array $allowed,
    array $denied) {

    $method_name = $method->getAPIMethodName();

    foreach ($allowed as $params) {
      $this->assertEqual(
        $scope,
        $method->getRequiredScopeForRequest($this->newRequest($params)),
        pht('"%s" is allowed with %s', $method_name, json_encode($params)));
    }

    foreach ($denied as $params) {
      $this->assertEqual(
        ConduitAPIMethod::SCOPE_NEVER,
        $method->getRequiredScopeForRequest($this->newRequest($params)),
        pht('"%s" is denied with %s', $method_name, json_encode($params)));
    }
  }

  private function newRequest(array $params) {
    return new ConduitAPIRequest($params, false);
  }

}

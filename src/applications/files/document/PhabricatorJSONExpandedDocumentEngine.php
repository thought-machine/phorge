<?php

/**
 * Renders JSON like @{class:PhabricatorJSONDocumentEngine}, but additionally
 * expands escaped newlines inside string values into real line breaks (without
 * reformatting the rest of the document), and supports rendering side-by-side
 * diffs. This makes diffs of JSON files which
 * contain long multi-line strings (like documentation) reviewable.
 */
final class PhabricatorJSONExpandedDocumentEngine
  extends PhabricatorTextDocumentEngine {

  const ENGINEKEY = 'json-expanded';

  public function getViewAsLabel(PhabricatorDocumentRef $ref) {
    return pht('View as JSON (Expanded Strings)');
  }

  protected function getDocumentIconIcon(PhabricatorDocumentRef $ref) {
    return 'fa-align-left';
  }

  protected function getContentScore(PhabricatorDocumentRef $ref) {
    // Never selected by default, only available via "View As".
    return 500;
  }

  protected function canRenderDocumentType(PhabricatorDocumentRef $ref) {
    $name = $ref->getName();
    if ($name !== null && preg_match('/\.json\z/', $name)) {
      return true;
    }

    return $ref->isProbablyJSON();
  }

  public function canDiffDocuments(
    ?PhabricatorDocumentRef $uref = null,
    ?PhabricatorDocumentRef $vref = null) {
    return true;
  }

  public function newEngineBlocks(
    ?PhabricatorDocumentRef $uref = null,
    ?PhabricatorDocumentRef $vref = null) {

    $blocks = new PhabricatorDocumentEngineBlocks();

    try {
      $u_blocks = array();
      if ($uref) {
        $u_blocks = $this->newDiffBlocks($uref);
      }

      $v_blocks = array();
      if ($vref) {
        $v_blocks = $this->newDiffBlocks($vref);
      }

      $blocks->addBlockList($uref, $u_blocks);
      $blocks->addBlockList($vref, $v_blocks);
    } catch (Exception $ex) {
      phlog($ex);
      $blocks->addMessage($ex->getMessage());
    }

    return $blocks;
  }

  public function newBlockDiffViews(
    PhabricatorDocumentRef $uref,
    PhabricatorDocumentEngineBlock $ublock,
    PhabricatorDocumentRef $vref,
    PhabricatorDocumentEngineBlock $vblock) {

    $u_line = $ublock->getContent();
    $v_line = $vblock->getContent();

    $intraline = ArcanistDiffUtils::generateIntralineDiff($u_line, $v_line);

    $u_content = PhabricatorDifferenceEngine::applyIntralineDiff(
      phutil_escape_html($u_line),
      $intraline[0]);
    $v_content = PhabricatorDifferenceEngine::applyIntralineDiff(
      phutil_escape_html($v_line),
      $intraline[1]);

    return id(new PhabricatorDocumentEngineBlockDiff())
      ->setOldContent($this->newLineView($u_content))
      ->addOldClass('old')
      ->setNewContent($this->newLineView($v_content))
      ->addNewClass('new');
  }

  public function newBlockContentView(
    PhabricatorDocumentRef $ref,
    PhabricatorDocumentEngineBlock $block) {
    return $this->newLineView($block->getContent());
  }

  private function newLineView($content) {
    return phutil_tag(
      'div',
      array(
        'class' => 'PhabricatorMonospaced remarkup-code',
        'style' => 'white-space: pre-wrap; word-break: break-all; '.
                   'padding: 0 8px;',
      ),
      $content);
  }

  private function newDiffBlocks(PhabricatorDocumentRef $ref) {
    $lines = $this->newExpandedLines($this->loadTextData($ref));

    $idx = 1;
    $blocks = array();
    foreach ($lines as $line) {
      $hash = PhabricatorHash::digestWithNamedKey(
        $line,
        'document-engine.content-digest');

      $blocks[] = id(new PhabricatorDocumentEngineBlock())
        ->setBlockKey($idx)
        ->setDifferenceHash($hash)
        ->setContent($line);

      $idx++;
    }

    return $blocks;
  }

  protected function newDocumentContent(PhabricatorDocumentRef $ref) {
    $lines = $this->newExpandedLines($this->loadTextData($ref));

    return array(
      null,
      $this->newTextDocumentContent($ref, implode("\n", $lines)),
    );
  }

  /**
   * Turn each "\n" escape in the raw document into a real line break.
   *
   * Continuation lines are indented one level past the line they came from,
   * and the "\n" escape itself is dropped. This works on the raw text rather
   * than decoding and re-encoding the JSON, so the original layout is kept
   * and the document does not need to be valid JSON.
   */
  private function newExpandedLines($raw_data) {
    $lines = array();
    foreach (phutil_split_lines($raw_data, false) as $line) {
      preg_match('/^\s*/', $line, $matches);
      $indent = $matches[0].'  ';

      // Visit every escape sequence (a backslash plus one character) from
      // left to right. Matching escapes in pairs means "\\n" (an escaped
      // backslash followed by "n") is consumed as one escape and is not
      // mistaken for a "\n".
      $expanded = preg_replace_callback(
        '/\\\\./',
        function (array $match) use ($indent) {
          if ($match[0] === '\\n') {
            return "\n".$indent;
          }
          return $match[0];
        },
        $line);

      foreach (explode("\n", $expanded) as $expanded_line) {
        $lines[] = $expanded_line;
      }
    }

    return $lines;
  }

}

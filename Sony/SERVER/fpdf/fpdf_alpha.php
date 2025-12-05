<?php
require('fpdf.php');

class AlphaPDF extends FPDF {
    protected $extgstates = [];

    function SetAlpha($alpha, $bm = 'Normal') {
        // Set transparency for PDF
        $gs = $this->_getgs($alpha, $bm);
        $this->_out(sprintf('/GS%d gs', $gs));
    }

    function _getgs($alpha, $bm) {
        foreach ($this->extgstates as $i => $extgstate) {
            if ($extgstate['alpha'] == $alpha && $extgstate['bm'] == $bm)
                return $i + 1;
        }
        $i = count($this->extgstates);
        $this->extgstates[$i]['alpha'] = $alpha;
        $this->extgstates[$i]['bm'] = $bm;
        return $i + 1;
    }

    function _enddoc() {
        if (!empty($this->extgstates) && $this->PDFVersion < '1.4')
            $this->PDFVersion = '1.4';
        parent::_enddoc();
    }

    function _putextgstates() {
        for ($i = 1; $i <= count($this->extgstates); $i++) {
            $extgstate = $this->extgstates[$i - 1];
            $this->_newobj();
            $this->_out('<</Type /ExtGState');
            $this->_out(sprintf('/ca %.3F', $extgstate['alpha']));
            $this->_out(sprintf('/CA %.3F', $extgstate['alpha']));
            $this->_out('/BM /' . $extgstate['bm']);
            $this->_out('>>');
            $this->_out('endobj');
        }
    }

    function _putresourcedict() {
        parent::_putresourcedict();
        $this->_out('/ExtGState <<');
        for ($i = 1; $i <= count($this->extgstates); $i++) {
            $this->_out('/GS' . $i . ' ' . ($this->n + $i) . ' 0 R');
        }
        $this->_out('>>');
    }

    function _putresources() {
        $this->_putextgstates();
        parent::_putresources();
    }
}
